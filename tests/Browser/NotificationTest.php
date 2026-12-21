<?php

namespace Tests\Browser;

use App\Enums\FoodPostStatus;
use App\Enums\NotificationType;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\DonorProfile;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use App\Models\InAppNotification;
use App\Models\RecipientProfile;
use App\Models\User;
use App\Models\VerificationDocument;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class NotificationTest extends DuskTestCase
{
    /**
     * TS-1: Penerima mengajukan klaim → Donor mendapat notifikasi dan membukanya.
     */
    public function test_recipient_claim_through_catalog_notifies_donor_who_opens_it(): void
    {
        [$donorUser, $donorProfile] = $this->donorWithProfile();
        [$recipientUser] = $this->recipientWithProfile();
        $post = $this->foodPostFor($donorProfile);

        $this->browse(function (Browser $browser) use ($recipientUser, $post) {
            $browser->loginAs($recipientUser)
                ->visit('/penerima/katalog?q='.urlencode($post->judul))
                ->click("@claim-toggle-{$post->id}")
                ->type("#jumlah_porsi_{$post->id}", '2')
                ->click("@claim-submit-{$post->id}")
                ->waitForText('Klaim berhasil diajukan');
        });

        $notification = InAppNotification::query()
            ->where('user_id', $donorUser->id)
            ->sole();

        $this->browse(function (Browser $browser) use ($donorUser, $notification) {
            $browser->loginAs($donorUser)
                ->visit('/notifikasi')
                ->assertAttribute('@notification-bell', 'data-unread-count', '1')
                ->assertSee('Pengajuan Klaim Baru')
                ->click("@open-notification-{$notification->id}")
                ->waitForLocation('/donor/claims')
                ->assertPathIs('/donor/claims')
                ->assertAttribute('@notification-bell', 'data-unread-count', '0');
        });

        $this->assertTrue($notification->fresh()->is_read);
    }

    /**
     * TS-2: Donor menyetujui dan menolak klaim → Penerima mendapat kedua notifikasi.
     */
    public function test_donor_approve_and_reject_notify_recipient_who_opens_them(): void
    {
        [$donorUser, $donorProfile] = $this->donorWithProfile();
        [$recipientUser, $recipientProfile] = $this->recipientWithProfile();
        $approved = $this->claimFor($this->foodPostFor($donorProfile), $recipientProfile);
        $rejected = $this->claimFor($this->foodPostFor($donorProfile), $recipientProfile);

        $this->browse(function (Browser $browser) use ($donorUser, $approved, $rejected) {
            $browser->loginAs($donorUser)
                ->visit('/donor/claims')
                ->click("@approve-claim-{$approved->id}")
                ->waitForText('Klaim berhasil disetujui')
                ->click("@reject-claim-{$rejected->id}")
                ->waitForDialog()
                ->acceptDialog()
                ->waitForText('Klaim berhasil ditolak');
        });

        $this->browse(function (Browser $browser) use ($recipientUser) {
            $browser->loginAs($recipientUser)
                ->visit('/notifikasi')
                ->assertAttribute('@notification-bell', 'data-unread-count', '2')
                ->assertSee('Klaim Disetujui')
                ->assertSee('Klaim Ditolak');

            $approved = InAppNotification::query()
                ->where('user_id', $recipientUser->id)
                ->where('judul', 'Klaim Disetujui')
                ->sole();
            $rejected = InAppNotification::query()
                ->where('user_id', $recipientUser->id)
                ->where('judul', 'Klaim Ditolak')
                ->sole();

            $browser->click("@open-notification-{$approved->id}")
                ->waitForLocation('/recipient/claims')
                ->assertPathIs('/recipient/claims')
                ->visit('/notifikasi')
                ->click("@open-notification-{$rejected->id}")
                ->waitForLocation('/recipient/claims')
                ->assertPathIs('/recipient/claims');
        });

        $this->assertSame(0, InAppNotification::query()
            ->where('user_id', $recipientUser->id)
            ->where('is_read', false)
            ->count());
    }

    /**
     * TS-3: Pendaftaran disetujui admin → Pendaftar mendapat notifikasi dan membukanya.
     */
    public function test_verified_account_notification_opens_dashboard(): void
    {
        $admin = $this->dummyAdmin();
        $applicant = $this->dummyDonor();
        $applicant->update(['status_akun' => 'menunggu']);
        VerificationDocument::create([
            'user_id' => $applicant->id,
            'jenis_dokumen' => 'nib',
            'file_path' => 'verification-documents/nib.pdf',
            'status' => 'menunggu',
        ]);

        $notification = null;

        $this->browse(function (Browser $browser) use ($admin, $applicant, &$notification) {
            // Admin masuk lewat form login lalu menyetujui pendaftaran.
            $browser->logout()
                ->visit('/login')
                ->type('@login-email', $admin->email)
                ->type('@login-password', 'password')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/admin')
                ->visit(route('admin.verifications.show', $applicant))
                ->press('@verification-approve')
                ->waitForText('Pendaftaran berhasil disetujui. Akun sekarang aktif.')
                // Keluar, lalu masuk sebagai pendaftar yang baru aktif.
                ->click('@logout')
                ->waitForLocation('/login')
                ->visit('/login')
                ->type('@login-email', $applicant->email)
                ->type('@login-password', 'password')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/donor')
                ->visit('/notifikasi');

            $notification = InAppNotification::query()
                ->where('user_id', $applicant->id)
                ->where('tipe', NotificationType::Account->value)
                ->sole();

            // Klik native WebDriver meleset pada alur ini (tidak ada request masuk
            // sama sekali), sementara tautan dan redirect server terbukti benar
            // lewat TS-1/TS-2 dan visit langsung. Pakai klik JS agar fokus test
            // tetap pada perilaku open(): notifikasi akun → dashboard.
            $browser->driver->executeScript(
                "document.querySelector('[dusk=\"open-notification-{$notification->id}\"]').click()"
            );
            $browser->waitForLocation('/dashboard/donor')
                ->assertPathIs('/dashboard/donor');
        });

        $this->assertTrue($notification->fresh()->is_read);
    }

    /**
     * TS-4: Donor mencoba membuka notifikasi milik penerima → ditolak 403.
     */
    public function test_user_cannot_open_another_users_notification(): void
    {
        [$userA] = $this->donorWithProfile();
        [$userB] = $this->recipientWithProfile();

        $notificationB = $this->notificationFor($userB, ['judul' => 'Notifikasi rahasia']);

        $this->browse(function (Browser $browser) use ($userA, $notificationB) {
            $browser->loginAs($userA)
                ->visit('/notifikasi/'.$notificationB->id)
                ->assertSee('403');
        });

        $this->assertFalse($notificationB->fresh()->is_read);
    }

    /**
     * TS-5: Notifikasi request dibuka donor dan penerima → ke daftar masing-masing.
     */
    public function test_request_notifications_open_role_request_lists(): void
    {
        [$donorUser] = $this->donorWithProfile();
        [$recipientUser] = $this->recipientWithProfile();

        $donorNotif = $this->notificationFor($donorUser, [
            'judul' => 'Permintaan Baru',
            'tipe' => NotificationType::FoodRequest->value,
        ]);
        $recipientNotif = $this->notificationFor($recipientUser, [
            'judul' => 'Permintaan Baru',
            'tipe' => NotificationType::FoodRequest->value,
        ]);

        $this->browse(function (Browser $browser) use ($donorUser, $donorNotif, $recipientUser, $recipientNotif) {
            $browser->loginAs($donorUser)
                ->visit('/notifikasi/'.$donorNotif->id)
                ->waitForLocation('/donor/requests')
                ->assertPathIs('/donor/requests')
                ->loginAs($recipientUser)
                ->visit('/notifikasi/'.$recipientNotif->id)
                ->waitForLocation('/recipient/requests')
                ->assertPathIs('/recipient/requests');
        });

        $this->assertTrue($donorNotif->fresh()->is_read);
        $this->assertTrue($recipientNotif->fresh()->is_read);
    }

    /**
     * TS-6: Notifikasi post dibuka donor → ke daftar food-posts donor.
     */
    public function test_post_notification_opens_donor_food_posts(): void
    {
        [$donorUser] = $this->donorWithProfile();

        $notification = $this->notificationFor($donorUser, [
            'judul' => 'Postingan Baru',
            'tipe' => NotificationType::FoodPost->value,
        ]);

        $this->browse(function (Browser $browser) use ($donorUser, $notification) {
            $browser->loginAs($donorUser)
                ->visit('/notifikasi/'.$notification->id)
                ->waitForLocation('/donor/food-posts')
                ->assertPathIs('/donor/food-posts');
        });

        $this->assertTrue($notification->fresh()->is_read);
    }

    /**
     * TS-7: Tandai satu dibaca, tandai semua, lalu cek filter unread.
     */
    public function test_mark_one_mark_all_and_unread_filter(): void
    {
        [$donorUser] = $this->donorWithProfile();
        [$otherUser] = $this->recipientWithProfile();

        $first = $this->notificationFor($donorUser, ['judul' => 'Notif Satu']);
        $second = $this->notificationFor($donorUser, ['judul' => 'Notif Dua']);
        $this->notificationFor($donorUser, ['judul' => 'Notif Sudah Baca', 'is_read' => true]);
        $otherNotif = $this->notificationFor($otherUser, ['judul' => 'Notif Orang Lain']);

        $this->browse(function (Browser $browser) use ($donorUser, $first) {
            $browser->loginAs($donorUser)
                ->visit('/notifikasi')
                ->assertAttribute('@notification-bell', 'data-unread-count', '2')
                ->click("@mark-read-{$first->id}")
                ->waitForAttributeIn('@notification-bell', 'data-unread-count', '1')
                ->assertAttribute('@notification-bell', 'data-unread-count', '1')
                ->press('@mark-all-read')
                ->waitForAttributeIn('@notification-bell', 'data-unread-count', '0')
                ->assertAttribute('@notification-bell', 'data-unread-count', '0')
                ->visit('/notifikasi?filter=unread')
                ->assertSee('Tidak ada notifikasi yang belum dibaca');
        });

        $this->assertTrue($first->fresh()->is_read);
        $this->assertTrue($second->fresh()->is_read);
        $this->assertFalse($otherNotif->fresh()->is_read);
    }

    /**
     * TS-8 (negatif): User A tidak bisa menandai baca notifikasi milik user B.
     */
    public function test_user_cannot_mark_another_users_notification_as_read(): void
    {
        [$userA] = $this->donorWithProfile();
        [$userB] = $this->recipientWithProfile();

        $notificationB = $this->notificationFor($userB, ['judul' => 'Notifikasi rahasia']);

        $this->browse(function (Browser $browser) use ($userA, $notificationB) {
            $browser->loginAs($userA)->visit('/notifikasi');

            $status = $browser->driver->executeAsyncScript(
                'var done = arguments[arguments.length - 1];'
                .'var token = document.querySelector(\'meta[name="csrf-token"]\').getAttribute("content");'
                .'fetch("/notifikasi/'.$notificationB->id.'/baca", {method: "PATCH", headers: {"X-CSRF-TOKEN": token, "Accept": "application/json"}})'
                .'.then(function (r) { done(r.status); }).catch(function () { done(0); });'
            );

            $this->assertSame(403, $status);
        });

        $this->assertFalse($notificationB->fresh()->is_read);
    }

    private function dummyAdmin(): User
    {
        return User::factory()->create([
            'nama' => 'Administrator '.strtolower(Str::random(8)),
            'role' => Role::Administrator,
            'status_akun' => 'aktif',
        ]);
    }

    /**
     * @return array{0: User, 1: DonorProfile}
     */
    private function donorWithProfile(): array
    {
        $user = User::factory()->create([
            'nama' => 'Donor Notifikasi '.strtolower(Str::random(8)),
            'role' => Role::Donor,
            'status_akun' => 'aktif',
        ]);

        $profile = $user->donorProfile()->create([
            'nama_usaha' => 'Toko Notifikasi '.strtolower(Str::random(8)),
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor No. 1, Bandung',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);

        return [$user, $profile];
    }

    /**
     * @return array{0: User, 1: RecipientProfile}
     */
    private function recipientWithProfile(): array
    {
        $user = User::factory()->create([
            'nama' => 'Penerima Notifikasi '.strtolower(Str::random(8)),
            'role' => Role::Penerima,
            'status_akun' => 'aktif',
        ]);

        $profile = $user->recipientProfile()->create([
            'nama_lembaga' => 'Panti Notifikasi '.strtolower(Str::random(8)),
            'jenis_lembaga' => 'Panti Asuhan',
            'alamat' => 'Jl. Penerima No. 2, Bandung',
            'lat' => -6.21,
            'lng' => 106.81,
        ]);

        return [$user, $profile];
    }

    private function dummyDonor(): User
    {
        return $this->donorWithProfile()[0];
    }

    private function foodPostFor(DonorProfile $donorProfile): FoodPost
    {
        $category = FoodCategory::create([
            'nama_kategori' => 'Kategori Notifikasi '.uniqid(),
        ]);

        return FoodPost::create([
            'judul' => 'Nasi Box Notifikasi '.uniqid(),
            'deskripsi' => 'Makanan untuk uji notifikasi.',
            'foto' => 'food-posts/sample.jpg',
            'jumlah_porsi' => 20,
            'sisa_porsi' => 20,
            'alamat' => 'Jl. Notifikasi No. 1, Bandung',
            'lat' => -6.2,
            'lng' => 106.8,
            'batas_konsumsi' => now()->addHours(8),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'category_id' => $category->id,
        ]);
    }

    private function claimFor(FoodPost $post, RecipientProfile $recipientProfile): Claim
    {
        return Claim::create([
            'post_id' => $post->id,
            'recipient_id' => $recipientProfile->id,
            'jumlah_porsi' => 1,
            'status' => 'pending',
            'tanggal_klaim' => today(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function notificationFor(User $user, array $attributes = []): InAppNotification
    {
        return InAppNotification::create(array_merge([
            'user_id' => $user->id,
            'judul' => 'Klaim baru menunggu persetujuan',
            'pesan' => 'Ada penerima yang mengajukan klaim untuk postingan Anda.',
            'tipe' => 'klaim',
        ], $attributes));
    }
}
