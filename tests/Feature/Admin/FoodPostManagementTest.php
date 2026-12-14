<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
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
use App\Services\Admin\FoodPostWithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

class FoodPostManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_tc_25_01_administrator_melihat_daftar_semua_postingan_dari_seluruh_donor(): void
    {
        $admin = $this->createAdmin();
        [, $donorA] = $this->createDonor('Warung Donor A');
        [, $donorB] = $this->createDonor('Resto Donor B');
        $category = FoodCategory::create(['nama_kategori' => 'Makanan Berat']);

        $postA = $this->createFoodPost($donorA, $category, [
            'judul' => 'Nasi Ayam Donor A',
            'jumlah_porsi' => 15,
            'sisa_porsi' => 12,
        ]);
        $postB = $this->createFoodPost($donorB, $category, [
            'judul' => 'Soto Daging Donor B',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.food-posts.index'));

        $response->assertOk()
            ->assertSee($postA->judul)
            ->assertSee($postB->judul)
            ->assertSee('Warung Donor A')
            ->assertSee('Resto Donor B')
            ->assertSee('Makanan Berat')
            ->assertSee('12')
            ->assertSee('dari 15')
            ->assertSee('Tersedia')
            ->assertSee(route('admin.food-posts.show', $postA), false)
            ->assertSee(route('admin.food-posts.show', $postB), false)
            ->assertDontSee('Buat Postingan')
            ->assertDontSee('/admin/food-posts/create')
            ->assertDontSee('/admin/food-posts/'.$postA->id.'/edit');

        // Route create/edit/destroy tidak lagi tersedia untuk Administrator
        $this->actingAs($admin)->get('/admin/food-posts/create')->assertNotFound();
    }

    public function test_tc_25_02_pencarian_dan_filter_status_donor_serta_kategori(): void
    {
        $admin = $this->createAdmin();
        [, $donorA] = $this->createDonor('Dapur Donor A');
        [, $donorB] = $this->createDonor('Dapur Donor B');
        $catKarbo = FoodCategory::create(['nama_kategori' => 'Karbohidrat']);
        $catBuah = FoodCategory::create(['nama_kategori' => 'Buah']);

        $matching = $this->createFoodPost($donorA, $catKarbo, [
            'judul' => 'Nasi Ayam Bakar Spesial',
            'status' => FoodPostStatus::Tersedia,
        ]);
        $wrongStatus = $this->createFoodPost($donorA, $catKarbo, [
            'judul' => 'Nasi Goreng Habis',
            'status' => FoodPostStatus::Habis,
            'sisa_porsi' => 0,
        ]);
        $wrongDonor = $this->createFoodPost($donorB, $catKarbo, [
            'judul' => 'Nasi Uduk Donor B',
            'status' => FoodPostStatus::Tersedia,
        ]);
        $wrongCategory = $this->createFoodPost($donorA, $catBuah, [
            'judul' => 'Nasi Buah Unik',
            'status' => FoodPostStatus::Tersedia,
        ]);

        $filtered = $this->actingAs($admin)->get(route('admin.food-posts.index', [
            'q' => 'Nasi',
            'status' => FoodPostStatus::Tersedia->value,
            'donor_id' => $donorA->id,
            'category_id' => $catKarbo->id,
        ]));

        $filtered->assertOk()
            ->assertSee($matching->judul)
            ->assertDontSee($wrongStatus->judul)
            ->assertDontSee($wrongDonor->judul)
            ->assertDontSee($wrongCategory->judul);

        // Empty state ketika tidak ada hasil cocok
        $empty = $this->actingAs($admin)->get(route('admin.food-posts.index', [
            'q' => 'MenuYangTidakPernahAdaXYZ',
        ]));

        $empty->assertOk()
            ->assertSee('Tidak ada postingan makanan');

        // Pagination (10 item per halaman)
        foreach (range(1, 9) as $i) {
            $this->createFoodPost($donorA, $catKarbo, ['judul' => sprintf('Menu Tambahan %02d', $i)]);
        }

        $page2 = $this->actingAs($admin)->get(route('admin.food-posts.index', ['page' => 2]));
        $page2->assertOk();
        $this->assertCount(3, $page2->viewData('foodPosts'));
    }

    public function test_tc_25_03_detail_postingan_menampilkan_data_lengkap_dan_ringkasan_klaim(): void
    {
        $admin = $this->createAdmin();
        [, $donor] = $this->createDonor('Katering Berkah');
        [, $recipient1] = $this->createRecipient('Panti Harapan 1');
        [, $recipient2] = $this->createRecipient('Panti Harapan 2');
        [, $recipient3] = $this->createRecipient('Panti Harapan 3');
        $category = FoodCategory::create(['nama_kategori' => 'Protein']);

        $post = $this->createFoodPost($donor, $category, [
            'judul' => 'Nasi Ayam Box Detail',
            'deskripsi' => 'Deskripsi lengkap makanan siap santap.',
            'lokasi_penjemputan' => 'Lobby Utama Katering Berkah',
            'alamat' => 'Jl. Merdeka No. 45, Bandung',
            'catatan_kurir' => 'Masuk lewat pintu samping dapur.',
            'jumlah_porsi' => 20,
            'sisa_porsi' => 15,
        ]);

        $this->createClaim($post, $recipient1, 'pending', 2);
        $this->createClaim($post, $recipient2, 'completed', 3);
        $this->createClaim($post, $recipient3, 'rejected', 1);

        $response = $this->actingAs($admin)->get(route('admin.food-posts.show', $post));

        $response->assertOk()
            ->assertSee('Nasi Ayam Box Detail')
            ->assertSee('Deskripsi lengkap makanan siap santap.')
            ->assertSee('Lobby Utama Katering Berkah')
            ->assertSee('Jl. Merdeka No. 45, Bandung')
            ->assertSee('Masuk lewat pintu samping dapur.')
            ->assertSee('Katering Berkah')
            ->assertSee('15 dari 20 porsi')
            ->assertSee('Ringkasan Klaim');

        $summary = $response->viewData('claimSummary');
        $this->assertSame(1, $summary['menunggu']);
        $this->assertSame(0, $summary['disetujui']);
        $this->assertSame(1, $summary['selesai']);
        $this->assertSame(1, $summary['ditolak']);
        $this->assertSame(3, $summary['total']);
    }

    public function test_tc_25_04_administrator_menarik_postingan_tersedia_tanpa_klaim(): void
    {
        $admin = $this->createAdmin();
        [$donorUser, $donor] = $this->createDonor('Resto Donor A');
        $category = FoodCategory::create(['nama_kategori' => 'Karbohidrat']);

        $post = $this->createFoodPost($donor, $category, [
            'judul' => 'Nasi Ayam Box',
            'status' => FoodPostStatus::Tersedia,
        ]);

        $reason = 'Foto tidak sesuai dengan makanan yang dijelaskan';

        $response = $this->actingAs($admin)->post(route('admin.food-posts.withdraw', $post), [
            'alasan_penarikan' => $reason,
        ]);

        $response->assertRedirect(route('admin.food-posts.show', $post))
            ->assertSessionHas('status', 'Postingan makanan berhasil ditarik dari katalog.');

        $post->refresh();
        $this->assertSame(FoodPostStatus::Ditarik, $post->status);
        $this->assertSame($reason, $post->alasan_penarikan);
        $this->assertNotNull($post->ditarik_at);
        $this->assertSame($admin->id, $post->ditarik_oleh);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $donorUser->id,
            'judul' => 'Postingan Ditarik',
            'tipe' => NotificationType::FoodPost->value,
        ]);

        $notif = InAppNotification::where('user_id', $donorUser->id)->first();
        $this->assertNotNull($notif);
        $this->assertStringContainsString($reason, $notif->pesan);

        // Tombol tarik tidak tampil lagi setelah ditarik
        $this->actingAs($admin)
            ->get(route('admin.food-posts.show', $post))
            ->assertOk()
            ->assertSee('Ditarik')
            ->assertSee($reason)
            ->assertDontSee('open-withdraw-modal');
    }

    public function test_tc_25_05_menarik_postingan_yang_memiliki_klaim_pending(): void
    {
        $admin = $this->createAdmin();
        [$donorUser, $donor] = $this->createDonor('Resto Donor A');
        [$recipientUser, $recipient] = $this->createRecipient('Panti Penerima 1');
        $category = FoodCategory::create(['nama_kategori' => 'Protein']);

        $post = $this->createFoodPost($donor, $category, [
            'judul' => 'Ayam Bakar Kotak',
            'status' => FoodPostStatus::Tersedia,
        ]);
        $pendingClaim = $this->createClaim($post, $recipient, 'pending', 3);

        $reason = 'Kemasan makanan tidak layak distribusi';

        $response = $this->actingAs($admin)->post(route('admin.food-posts.withdraw', $post), [
            'alasan_penarikan' => $reason,
        ]);

        $response->assertRedirect(route('admin.food-posts.show', $post))
            ->assertSessionHas('status');

        $this->assertSame(FoodPostStatus::Ditarik, $post->fresh()->status);
        $this->assertSame('rejected', $pendingClaim->fresh()->status);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $donorUser->id,
            'judul' => 'Postingan Ditarik',
            'tipe' => NotificationType::FoodPost->value,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $recipientUser->id,
            'judul' => 'Klaim Ditolak',
            'tipe' => NotificationType::Claim->value,
        ]);
    }

    public function test_tc_25_06_postingan_ditarik_hilang_dari_katalog_dan_tampil_ditarik_pada_donor(): void
    {
        $admin = $this->createAdmin();
        [$donorUser, $donor] = $this->createDonor('Resto Donor A');
        [$recipientUser, $recipient] = $this->createRecipient('Panti Penerima 1');
        $category = FoodCategory::create(['nama_kategori' => 'Karbohidrat']);

        $post = $this->createFoodPost($donor, $category, [
            'judul' => 'Nasi Ayam Box Ditarik',
            'status' => FoodPostStatus::Tersedia,
        ]);
        $this->createClaim($post, $recipient, 'pending', 2);

        $reason = 'Foto tidak sesuai dengan makanan yang dijelaskan';

        $this->actingAs($admin)
            ->post(route('admin.food-posts.withdraw', $post), ['alasan_penarikan' => $reason])
            ->assertRedirect(route('admin.food-posts.show', $post));

        // 1. Penerima: postingan hilang dari katalog & tidak dapat diklaim
        $catalogResponse = $this->actingAs($recipientUser)
            ->get(route('recipient.catalog.index'))
            ->assertOk();

        $catalogPostIds = collect($catalogResponse->viewData('foodPosts')->items())->pluck('id')->all();
        $this->assertNotContains($post->id, $catalogPostIds);

        [$otherRecipientUser] = $this->createRecipient('Panti Penerima Lain');
        $this->actingAs($otherRecipientUser)
            ->get(route('recipient.catalog.index'))
            ->assertOk()
            ->assertDontSee('Nasi Ayam Box Ditarik');

        $claimCountBefore = Claim::count();
        $this->actingAs($recipientUser)
            ->post(route('recipient.claims.store', $post), ['jumlah_porsi' => 1])
            ->assertSessionHasErrors('jumlah_porsi');
        $this->assertSame($claimCountBefore, Claim::count());

        // 2. Notifikasi Penerima mengarah ke halaman Klaim Saya
        $recipientNotif = InAppNotification::where('user_id', $recipientUser->id)
            ->where('judul', 'Klaim Ditolak')
            ->firstOrFail();

        $this->actingAs($recipientUser)
            ->get(route('notifications.open', $recipientNotif))
            ->assertRedirect(route('recipient.claims.index', [], false));

        // 3. Donor: melihat badge Ditarik + alasan (hanya baca) dan tidak bisa edit/hapus
        $this->actingAs($donorUser)
            ->get(route('donor.food-posts.index'))
            ->assertOk()
            ->assertSee('Nasi Ayam Box Ditarik')
            ->assertSee('Ditarik')
            ->assertSee($reason)
            ->assertSee('Hanya baca')
            ->assertDontSee(route('donor.food-posts.edit', $post), false);

        $this->actingAs($donorUser)
            ->get(route('donor.food-posts.edit', $post))
            ->assertRedirect(route('donor.food-posts.index'))
            ->assertSessionHas('error');

        $this->actingAs($donorUser)
            ->delete(route('donor.food-posts.destroy', $post))
            ->assertRedirect(route('donor.food-posts.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('food_posts', ['id' => $post->id, 'status' => FoodPostStatus::Ditarik->value]);

        // 4. Notifikasi Donor mengarah ke halaman Posting Makanan
        $donorNotif = InAppNotification::where('user_id', $donorUser->id)
            ->where('judul', 'Postingan Ditarik')
            ->firstOrFail();

        $this->actingAs($donorUser)
            ->get(route('notifications.open', $donorNotif))
            ->assertRedirect(route('donor.food-posts.index', [], false));
    }

    public function test_tc_25_07_alasan_penarikan_tidak_diisi(): void
    {
        $admin = $this->createAdmin();
        [, $donor] = $this->createDonor('Resto Donor A');
        $category = FoodCategory::create(['nama_kategori' => 'Karbohidrat']);

        $post = $this->createFoodPost($donor, $category, [
            'judul' => 'Nasi Ayam Box',
            'status' => FoodPostStatus::Tersedia,
        ]);

        foreach (['', '   '] as $emptyReason) {
            $response = $this->actingAs($admin)
                ->from(route('admin.food-posts.show', $post))
                ->post(route('admin.food-posts.withdraw', $post), [
                    'alasan_penarikan' => $emptyReason,
                ]);

            $response->assertRedirect(route('admin.food-posts.show', $post))
                ->assertSessionHasErrors([
                    'alasan_penarikan' => 'Alasan penarikan wajib diisi.',
                ]);
        }

        $post->refresh();
        $this->assertSame(FoodPostStatus::Tersedia, $post->status);
        $this->assertNull($post->alasan_penarikan);
        $this->assertNull($post->ditarik_at);
        $this->assertNull($post->ditarik_oleh);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_tc_25_08_postingan_memiliki_klaim_approved(): void
    {
        $admin = $this->createAdmin();
        [, $donor] = $this->createDonor('Resto Donor A');
        [, $recipient] = $this->createRecipient('Panti Penerima 1');
        $category = FoodCategory::create(['nama_kategori' => 'Protein']);

        $post = $this->createFoodPost($donor, $category, [
            'judul' => 'Rendang Sapi Approved',
            'status' => FoodPostStatus::Tersedia,
        ]);
        $approvedClaim = $this->createClaim($post, $recipient, 'approved', 2);

        $this->actingAs($admin)
            ->get(route('admin.food-posts.show', $post))
            ->assertOk()
            ->assertDontSee('open-withdraw-modal')
            ->assertSee('Postingan tidak dapat ditarik karena sudah memiliki klaim yang disetujui.');

        $response = $this->actingAs($admin)->post(route('admin.food-posts.withdraw', $post), [
            'alasan_penarikan' => 'Mencoba menarik postingan berklaim disetujui',
        ]);

        $response->assertRedirect(route('admin.food-posts.show', $post))
            ->assertSessionHas('error', 'Postingan tidak dapat ditarik karena sudah memiliki klaim yang disetujui.');

        $this->assertSame(FoodPostStatus::Tersedia, $post->fresh()->status);
        $this->assertSame('approved', $approvedClaim->fresh()->status);
        $this->assertNull($post->fresh()->alasan_penarikan);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_tc_25_09_postingan_sudah_kedaluwarsa_atau_sudah_ditarik(): void
    {
        $admin = $this->createAdmin();
        [, $donor] = $this->createDonor('Resto Donor A');
        $category = FoodCategory::create(['nama_kategori' => 'Buah']);

        $expiredPost = $this->createFoodPost($donor, $category, [
            'judul' => 'Buah Kedaluwarsa',
            'status' => FoodPostStatus::Kedaluwarsa,
            'batas_konsumsi' => now()->subHours(2),
        ]);

        $originalWithdrawnAt = Carbon::now()->subHours(3)->startOfSecond();
        $alreadyWithdrawnPost = $this->createFoodPost($donor, $category, [
            'judul' => 'Makanan Sudah Ditarik',
            'status' => FoodPostStatus::Ditarik,
            'alasan_penarikan' => 'Alasan penarikan awal',
            'ditarik_at' => $originalWithdrawnAt,
            'ditarik_oleh' => $admin->id,
        ]);

        // 1. Postingan kedaluwarsa ditolak
        $this->actingAs($admin)
            ->get(route('admin.food-posts.show', $expiredPost))
            ->assertOk()
            ->assertDontSee('open-withdraw-modal');

        $this->actingAs($admin)
            ->post(route('admin.food-posts.withdraw', $expiredPost), [
                'alasan_penarikan' => 'Coba tarik kedaluwarsa',
            ])
            ->assertRedirect(route('admin.food-posts.show', $expiredPost))
            ->assertSessionHas('error');

        $this->assertSame(FoodPostStatus::Kedaluwarsa, $expiredPost->fresh()->status);
        $this->assertNull($expiredPost->fresh()->alasan_penarikan);

        // 2. Postingan yang sudah ditarik ditolak & data awal tidak berubah
        $this->actingAs($admin)
            ->get(route('admin.food-posts.show', $alreadyWithdrawnPost))
            ->assertOk()
            ->assertDontSee('open-withdraw-modal');

        $this->actingAs($admin)
            ->post(route('admin.food-posts.withdraw', $alreadyWithdrawnPost), [
                'alasan_penarikan' => 'Alasan baru yang seharusnya ditolak',
            ])
            ->assertRedirect(route('admin.food-posts.show', $alreadyWithdrawnPost))
            ->assertSessionHas('error');

        $alreadyWithdrawnPost->refresh();
        $this->assertSame(FoodPostStatus::Ditarik, $alreadyWithdrawnPost->status);
        $this->assertSame('Alasan penarikan awal', $alreadyWithdrawnPost->alasan_penarikan);
        $this->assertTrue($originalWithdrawnAt->equalTo($alreadyWithdrawnPost->ditarik_at));
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_tc_25_10_pengguna_bukan_administrator_ditolak_403(): void
    {
        [$donorUser, $donor] = $this->createDonor('Resto Donor A');
        [$recipientUser, $recipient] = $this->createRecipient('Panti Penerima 1');
        $category = FoodCategory::create(['nama_kategori' => 'Karbohidrat']);

        $post = $this->createFoodPost($donor, $category, [
            'judul' => 'Nasi Kotak Proteksi Role',
            'status' => FoodPostStatus::Tersedia,
        ]);
        $claim = $this->createClaim($post, $recipient, 'pending', 1);

        foreach ([$donorUser, $recipientUser] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get(route('admin.food-posts.index'))->assertForbidden();
            $this->actingAs($nonAdmin)->get(route('admin.food-posts.show', $post))->assertForbidden();
            $this->actingAs($nonAdmin)->post(route('admin.food-posts.withdraw', $post), [
                'alasan_penarikan' => 'Upaya ilegal',
            ])->assertForbidden();
        }

        $this->assertSame(FoodPostStatus::Tersedia, $post->fresh()->status);
        $this->assertSame('pending', $claim->fresh()->status);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_tc_25_11_penyimpanan_gagal_di_tengah_proses_rollback(): void
    {
        $admin = $this->createAdmin();
        [, $donor] = $this->createDonor('Resto Donor A');
        [, $recipient] = $this->createRecipient('Panti Penerima 1');
        $category = FoodCategory::create(['nama_kategori' => 'Protein']);

        $post = $this->createFoodPost($donor, $category, [
            'judul' => 'Ayam Goreng Rollback',
            'status' => FoodPostStatus::Tersedia,
        ]);
        $pendingClaim = $this->createClaim($post, $recipient, 'pending', 2);

        InAppNotification::creating(function (): void {
            throw new RuntimeException('Simulasi error penyimpanan notifikasi');
        });

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Simulasi error penyimpanan notifikasi');

            app(FoodPostWithdrawalService::class)->withdraw(
                $post,
                $admin,
                'Alasan valid untuk uji rollback',
            );
        } finally {
            InAppNotification::flushEventListeners();
        }

        $post->refresh();
        $this->assertSame(FoodPostStatus::Tersedia, $post->status);
        $this->assertNull($post->alasan_penarikan);
        $this->assertNull($post->ditarik_at);
        $this->assertNull($post->ditarik_oleh);
        $this->assertSame('pending', $pendingClaim->fresh()->status);
        $this->assertDatabaseCount('notifications', 0);
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => Role::Administrator,
            'status_akun' => AccountStatus::Aktif,
        ]);
    }

    /**
     * @return array{0: User, 1: DonorProfile}
     */
    private function createDonor(string $namaUsaha): array
    {
        $user = User::factory()->create([
            'role' => Role::Donor,
            'status_akun' => AccountStatus::Aktif,
        ]);

        $profile = DonorProfile::create([
            'user_id' => $user->id,
            'nama_usaha' => $namaUsaha,
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor No. 1, Bandung',
            'lat' => -6.9175,
            'lng' => 107.6191,
        ]);

        return [$user, $profile];
    }

    /**
     * @return array{0: User, 1: RecipientProfile}
     */
    private function createRecipient(string $namaLembaga): array
    {
        $user = User::factory()->create([
            'role' => Role::Penerima,
            'status_akun' => AccountStatus::Aktif,
        ]);

        $profile = RecipientProfile::create([
            'user_id' => $user->id,
            'nama_lembaga' => $namaLembaga,
            'jenis_lembaga' => 'Panti Asuhan',
            'alamat' => 'Jl. Penerima No. 2, Bandung',
            'lat' => -6.9175,
            'lng' => 107.6191,
        ]);

        return [$user, $profile];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createFoodPost(DonorProfile $donor, FoodCategory $category, array $overrides = []): FoodPost
    {
        return FoodPost::create(array_merge([
            'judul' => 'Makanan Donasi',
            'deskripsi' => 'Makanan siap santap.',
            'foto' => 'seed/placeholder.webp',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'lokasi_penjemputan' => $donor->nama_usaha,
            'alamat' => $donor->alamat,
            'catatan_kurir' => null,
            'lat' => $donor->lat,
            'lng' => $donor->lng,
            'batas_konsumsi' => now()->addHours(6),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donor->id,
            'category_id' => $category->id,
        ], $overrides));
    }

    private function createClaim(FoodPost $post, RecipientProfile $recipient, string $status, int $portions): Claim
    {
        return Claim::create([
            'post_id' => $post->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => $portions,
            'status' => $status,
            'tanggal_klaim' => today(),
            'approved_at' => in_array($status, ['approved', 'completed'], true) ? now()->subHour() : null,
            'completed_at' => $status === 'completed' ? now() : null,
        ]);
    }
}
