<?php

namespace Tests\Browser;

use App\Enums\FoodPostStatus;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use App\Models\FoodReview;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class ReviewFeedbackTest extends DuskTestCase
{
    private const REVIEW_PAUSE = 1500;

    /**
     * TC-13-01: Penerima memberi ulasan (rating + komentar + foto) pada klaim selesai.
     */
    public function test_tc13_01_recipient_submits_ulasan_through_browser(): void
    {
        [$recipientUser, $claim] = $this->createFeedbackData();

        $this->browse(function (Browser $browser) use ($recipientUser, $claim) {
            $browser->logout()->visit('/login')
                ->type('@login-email', $recipientUser->email)
                ->type('@login-password', 'password')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/penerima')
                ->visit('/recipient/claims?claim='.$claim->id)
                ->waitFor('@claim-detail-modal-'.$claim->id)
                ->click('@beri-ulasan-'.$claim->id)
                ->waitForLocation('/recipient/reviews')
                ->waitFor('@ulasan-form-'.$claim->id)
                ->select('@ulasan-rating-'.$claim->id, '5')
                ->type('@ulasan-komentar-'.$claim->id, 'Makanan enak dan masih segar.')
                ->attach('@ulasan-foto-'.$claim->id, base_path('tests/Browser/fixtures/ulasan.png'))
                ->press('@ulasan-submit-'.$claim->id)
                ->waitForText('Ulasan berhasil dikirim')
                ->assertSee('Makanan enak dan masih segar.')
                ->pause(self::REVIEW_PAUSE);
        });

        $this->assertDatabaseHas('food_reviews', [
            'claim_id' => $claim->id,
            'rating' => 5,
            'jenis_feedback' => 'ulasan',
        ]);
    }

    /**
     * TC-13-02: Penerima melaporkan makanan tidak layak; admin mendapat notifikasi.
     */
    public function test_tc13_02_recipient_submits_laporan_and_admin_is_notified(): void
    {
        $admin = $this->adminUser();
        [$recipientUser, $claim] = $this->createFeedbackData();

        $this->browse(function (Browser $browser) use ($recipientUser, $claim) {
            $browser->logout()->visit('/login')
                ->type('@login-email', $recipientUser->email)
                ->type('@login-password', 'password')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/penerima')
                ->visit('/recipient/claims?claim='.$claim->id)
                ->waitFor('@claim-detail-modal-'.$claim->id)
                ->click('@laporkan-'.$claim->id)
                ->waitForLocation('/recipient/reviews')
                ->waitFor('@laporan-form-'.$claim->id)
                ->type('@laporan-komentar-'.$claim->id, 'Makanan basi dan berbau.')
                ->attach('@laporan-foto-'.$claim->id, base_path('tests/Browser/fixtures/ulasan.png'))
                ->press('@laporan-submit-'.$claim->id)
                ->waitForText('Laporan berhasil dikirim')
                ->assertSee('Makanan basi dan berbau.')
                ->pause(self::REVIEW_PAUSE);
        });

        $this->assertDatabaseHas('food_reviews', [
            'claim_id' => $claim->id,
            'rating' => null,
            'jenis_feedback' => 'laporan',
            'status_penanganan' => 'menunggu',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'judul' => 'Laporan Makanan Tidak Layak',
            'tipe' => 'laporan',
        ]);

        // Admin menyelesaikan laporan (simulasi PBI-14); penerima melihat tindak lanjutnya di riwayat.
        $review = \App\Models\FoodReview::where('claim_id', $claim->id)->sole();
        $review->update([
            'status_penanganan' => 'selesai',
            'tindak_lanjut' => 'Donor sudah ditegur dan diminta memperbaiki penyimpanan.',
        ]);

        $this->browse(function (Browser $browser) use ($recipientUser) {
            $browser->logout()->visit('/login')
                ->type('@login-email', $recipientUser->email)
                ->type('@login-password', 'password')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/penerima')
                ->visit('/recipient/reviews')
                ->assertSourceHas('Tindak lanjut administrator')
                ->assertSee('Donor sudah ditegur dan diminta memperbaiki penyimpanan.')
                ->pause(self::REVIEW_PAUSE);
        });
    }

    /**
     * TC-13-03: tombol tidak tampil sebelum serah terima; aksi langsung ditolak.
     */
    public function test_tc13_03_feedback_buttons_hidden_and_direct_post_rejected(): void
    {
        [$recipientUser, $claim] = $this->createApprovedClaimData();

        $this->browse(function (Browser $browser) use ($recipientUser, $claim) {
            $browser->logout()->visit('/login')
                ->type('@login-email', $recipientUser->email)
                ->type('@login-password', 'password')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/penerima')
                ->visit('/recipient/claims?claim='.$claim->id)
                ->assertMissing('@beri-ulasan-'.$claim->id)
                ->assertMissing('@laporkan-'.$claim->id)
                ->visit('/recipient/reviews')
                ->assertMissing('@ulasan-form-'.$claim->id);

            // Aksi langsung lewat browser pada klaim yang belum selesai.
            $browser->driver->executeScript(
                "const t=document.querySelector('input[name=\"_token\"]').value;"
                ."const f=document.createElement('form');f.method='POST';"
                ."f.action='/recipient/reviews/{$claim->id}/ulasan';"
                .'f.innerHTML=\'<input type="hidden" name="_token" value="\'+t+\'">'
                .'<input type="hidden" name="rating" value="5">'
                .'<input type="hidden" name="komentar" value="Makanan enak.">\';'
                .'document.body.appendChild(f);f.submit();'
            );
            $browser->waitForText('Klaim belum selesai')
                ->pause(self::REVIEW_PAUSE);
        });

        $this->assertDatabaseMissing('food_reviews', ['claim_id' => $claim->id]);
    }

    /**
     * TC-13-04: feedback kedua pada klaim yang sama ditolak lewat browser.
     */
    public function test_tc13_04_second_feedback_rejected_through_browser(): void
    {
        [$recipientUser, $claim] = $this->createReviewedClaimData();

        $this->browse(function (Browser $browser) use ($recipientUser, $claim) {
            $browser->logout()->visit('/login')
                ->type('@login-email', $recipientUser->email)
                ->type('@login-password', 'password')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/penerima')
                ->visit('/recipient/reviews?claim='.$claim->id)
                ->assertMissing('@ulasan-form-'.$claim->id)
                ->assertMissing('@laporan-form-'.$claim->id)
                ->assertSee('Ulasan pertama.');

            // Aksi langsung: kirim ulasan kedua lewat browser (foto opsional,
            // jadi rating + komentar cukup untuk mencapai guard feedback ganda).
            $browser->driver->executeScript(
                "const t=document.querySelector('input[name=\"_token\"]').value;"
                ."const f=document.createElement('form');f.method='POST';"
                ."f.action='/recipient/reviews/{$claim->id}/ulasan';"
                .'f.innerHTML=\'<input type="hidden" name="_token" value="\'+t+\'">'
                .'<input type="hidden" name="rating" value="5">'
                .'<input type="hidden" name="komentar" value="Ulasan kedua.">\';'
                .'document.body.appendChild(f);f.submit();'
            );
            $browser->waitForText('Klaim sudah memiliki feedback')
                ->pause(self::REVIEW_PAUSE);
        });

        $this->assertSame(1, FoodReview::where('claim_id', $claim->id)->count());
    }

    /**
     * TC-13-05: validasi form ulasan dan laporan tampil di browser.
     */
    public function test_tc13_05_form_validation_errors_shown_in_browser(): void
    {
        [$recipientUser, $claim] = $this->createFeedbackData();

        $this->browse(function (Browser $browser) use ($recipientUser, $claim) {
            $browser->logout()->visit('/login')
                ->type('@login-email', $recipientUser->email)
                ->type('@login-password', 'password')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/penerima')
                ->visit('/recipient/reviews?claim='.$claim->id.'&jenis=ulasan')
                ->waitFor('@ulasan-form-'.$claim->id)
                ->press('@ulasan-submit-'.$claim->id)
                ->waitForText('Rating wajib diisi')
                ->assertSee('Komentar wajib diisi.')
                ->select('@ulasan-rating-'.$claim->id, '5')
                ->type('@ulasan-komentar-'.$claim->id, 'Makanan enak.')
                ->attach('@ulasan-foto-'.$claim->id, base_path('tests/Browser/fixtures/legalitas.pdf'))
                ->press('@ulasan-submit-'.$claim->id)
                ->waitForText('Foto harus berupa gambar.');

            // Rating di luar 1-5 (opsi disuntik via JS karena select hanya berisi 1-5).
            foreach (['0' => 'Rating minimal 1.', '6' => 'Rating maksimal 5.'] as $badRating => $expectedError) {
                $browser->visit('/recipient/reviews?claim='.$claim->id.'&jenis=ulasan')
                    ->waitFor('@ulasan-form-'.$claim->id)
                    ->type('@ulasan-komentar-'.$claim->id, 'Makanan enak.')
                    ->driver->executeScript(
                        "const s=document.querySelector('[dusk=\"ulasan-rating-{$claim->id}\"]');"
                        ."s.add(new Option('{$badRating}','{$badRating}'));s.value='{$badRating}';"
                        ."s.dispatchEvent(new Event('change',{bubbles:true}));"
                    );
                $browser->press('@ulasan-submit-'.$claim->id)
                    ->waitForText($expectedError);
            }

            // Foto 3 MB melebihi batas 2 MB.
            $browser->visit('/recipient/reviews?claim='.$claim->id.'&jenis=ulasan')
                ->waitFor('@ulasan-form-'.$claim->id)
                ->select('@ulasan-rating-'.$claim->id, '5')
                ->type('@ulasan-komentar-'.$claim->id, 'Makanan enak.')
                ->attach('@ulasan-foto-'.$claim->id, base_path('tests/Browser/fixtures/besar.jpg'))
                ->press('@ulasan-submit-'.$claim->id)
                ->waitForText('Ukuran foto maksimal 2 MB.');

            // Laporan tanpa foto tetap wajib dan ditolak.
            $browser->visit('/recipient/reviews?claim='.$claim->id.'&jenis=laporan')
                ->waitFor('@laporan-form-'.$claim->id)
                ->type('@laporan-komentar-'.$claim->id, 'Makanan basi.')
                ->press('@laporan-submit-'.$claim->id)
                ->waitForText('Foto bukti wajib diunggah untuk laporan.')
                ->pause(self::REVIEW_PAUSE);
        });

        $this->assertDatabaseMissing('food_reviews', ['claim_id' => $claim->id]);
    }

    private function adminUser(): User
    {
        return User::updateOrCreate(
            ['email' => 'feedback-admin-'.Str::random(8).'@example.com'],
            [
                'nama' => 'Admin Feedback',
                'password' => bcrypt('password'),
                'no_hp' => '081200000009',
                'role' => Role::Administrator,
                'status_akun' => 'aktif',
            ],
        );
    }

    /**
     * Klaim approved (belum serah terima) untuk TC-13-03.
     *
     * @return array{0: User, 1: Claim}
     */
    private function createApprovedClaimData(): array
    {
        [$recipientUser, $claim] = $this->createFeedbackData(['status' => 'approved', 'completed_at' => null]);

        return [$recipientUser, $claim];
    }

    /**
     * Klaim completed yang sudah memiliki ulasan untuk TC-13-04.
     *
     * @return array{0: User, 1: Claim}
     */
    private function createReviewedClaimData(): array
    {
        [$recipientUser, $claim] = $this->createFeedbackData();

        FoodReview::create([
            'claim_id' => $claim->id,
            'rating' => 4,
            'komentar' => 'Ulasan pertama.',
            'jenis_feedback' => 'ulasan',
        ]);

        return [$recipientUser, $claim->fresh()];
    }

    /**
     * @return array{0: User, 1: Claim}
     */
    private function createFeedbackData(array $overrides = []): array
    {
        $suffix = Str::random(8);

        $donorUser = User::factory()->create([
            'email' => "feedback-donor-{$suffix}@example.com",
            'role' => Role::Donor,
            'status_akun' => 'aktif',
        ]);
        $donorProfile = $donorUser->donorProfile()->create([
            'nama_usaha' => "Toko Feedback {$suffix}",
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor No. 1, Bandung',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);

        $recipientUser = User::factory()->create([
            'email' => "feedback-penerima-{$suffix}@example.com",
            'role' => Role::Penerima,
            'status_akun' => 'aktif',
        ]);
        $recipientProfile = $recipientUser->recipientProfile()->create([
            'nama_lembaga' => "Panti Feedback {$suffix}",
            'jenis_lembaga' => 'Panti Asuhan',
            'alamat' => 'Jl. Penerima No. 2, Bandung',
            'lat' => -6.9,
            'lng' => 107.6,
        ]);

        $category = FoodCategory::create(['nama_kategori' => "Feedback {$suffix}"]);
        $post = FoodPost::create([
            'judul' => "Nasi Box Feedback {$suffix}",
            'deskripsi' => 'Nasi box untuk uji ulasan.',
            'foto' => 'seed/placeholder.webp',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Donor No. 1, Bandung',
            'lat' => -6.2,
            'lng' => 106.8,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'category_id' => $category->id,
        ]);
        $claim = Claim::create(array_merge([
            'post_id' => $post->id,
            'recipient_id' => $recipientProfile->id,
            'jumlah_porsi' => 2,
            'status' => 'completed',
            'metode_pengambilan' => Claim::METHOD_AMBIL_SENDIRI,
            'kode_verifikasi' => '4829'.random_int(10, 99),
            'tanggal_klaim' => today(),
            'approved_at' => now()->subDay(),
            'completed_at' => now(),
        ], $overrides));

        return [$recipientUser, $claim];
    }
}
