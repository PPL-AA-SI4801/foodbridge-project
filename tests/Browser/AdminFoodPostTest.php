<?php

namespace Tests\Browser;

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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use RuntimeException;
use Tests\DuskTestCase;

class AdminFoodPostTest extends DuskTestCase
{
    private static int $seq = 0;

    private static ?User $suiteAdmin = null;

    private static bool $adminLoggedInViaUi = false;

    private const TEST_PASSWORD = 'Password123!';

    private const DEFAULT_STEP_DELAY_MS = 1500;

    private function stepDelayMs(): int
    {
        return max(0, (int) env('DUSK_SLOW_MS', self::DEFAULT_STEP_DELAY_MS));
    }

    private function isSingleTestRun(): bool
    {
        $argv = $_SERVER['argv'] ?? [];

        foreach ($argv as $index => $arg) {
            if (str_starts_with($arg, '--filter=')) {
                $value = substr($arg, strlen('--filter='));

                return str_contains($value, 'test_') || str_contains($value, 'tc_25') || str_contains($value, '::');
            }

            if ($arg === '--filter' && isset($argv[$index + 1])) {
                $value = $argv[$index + 1];

                return str_contains($value, 'test_') || str_contains($value, 'tc_25') || str_contains($value, '::');
            }
        }

        return false;
    }

    private function uniqueToken(string $prefix): string
    {
        self::$seq++;

        return sprintf('%s-%d-%d-%s', strtolower($prefix), time(), self::$seq, strtolower(Str::random(4)));
    }

    private function uniqueEmail(string $prefix): string
    {
        return $this->uniqueToken($prefix).'@example.com';
    }

    /**
     * TC-25-01: Administrator melihat daftar semua postingan dari Donor A dan Donor B tanpa tombol CRUD.
     */
    public function test_tc_25_01_administrator_melihat_daftar_semua_postingan_dari_seluruh_donor(): void
    {
        $admin = $this->suiteAdmin();
        [, $donorA] = $this->createDonor('Warung Donor A');
        [, $donorB] = $this->createDonor('Resto Donor B');
        $category = $this->createCategory('Makanan Berat');

        $titleA = 'Nasi Ayam Donor A '.$this->uniqueToken('p1');
        $titleB = 'Soto Daging Donor B '.$this->uniqueToken('p2');

        $postA = $this->createFoodPost($donorA, $category, ['judul' => $titleA, 'jumlah_porsi' => 14, 'sisa_porsi' => 10]);
        $postB = $this->createFoodPost($donorB, $category, ['judul' => $titleB, 'jumlah_porsi' => 8, 'sisa_porsi' => 8]);

        $this->browse(function (Browser $browser) use ($admin, $donorA, $donorB, $category, $titleA, $titleB, $postA, $postB): void {
            $this->authenticateAdmin($browser, $admin);

            $browser->visit('/admin/food-posts')
                ->waitForText('Postingan Makanan')
                ->pause($this->stepDelayMs())
                ->assertSee($titleA)
                ->assertSee($titleB)
                ->assertSee($donorA->nama_usaha)
                ->assertSee($donorB->nama_usaha)
                ->assertSeeIn('@admin-food-post-row-'.$postA->id, $category->nama_kategori)
                ->assertSeeIn('@admin-food-post-row-'.$postA->id, '10')
                ->assertSeeIn('@admin-food-post-row-'.$postA->id, 'dari 14')
                ->assertSeeIn('@admin-food-post-row-'.$postA->id, $postA->batas_konsumsi->format('d/m/Y H:i'))
                ->assertSeeIn('@admin-food-post-row-'.$postA->id, 'Tersedia')
                ->assertPresent('@detail-post-'.$postA->id)
                ->assertPresent('@detail-post-'.$postB->id)
                ->assertDontSee('Buat Postingan Makanan')
                ->assertMissing('a[href$="/admin/food-posts/create"]')
                ->assertMissing('a[href$="/admin/food-posts/'.$postA->id.'/edit"]')
                ->pause($this->stepDelayMs());
        });
    }

    /**
     * TC-25-02: Pencarian dan filter kombinasi status, Donor, kategori, serta tampilan kosong.
     */
    public function test_tc_25_02_pencarian_dan_filter_status_donor_serta_kategori(): void
    {
        $admin = $this->suiteAdmin();
        [, $donorA] = $this->createDonor('Dapur Filter A');
        [, $donorB] = $this->createDonor('Dapur Filter B');
        $catKarbo = $this->createCategory('Karbo');
        $catBuah = $this->createCategory('Buah');
        $runKey = $this->uniqueToken('flt');

        $matchingTitle = 'Nasi Ayam Filter '.$runKey;
        $habisTitle = 'Nasi Habis Filter '.$runKey;
        $expiredTitle = 'Nasi Kedaluwarsa Filter '.$runKey;
        $withdrawnTitle = 'Nasi Ditarik Filter '.$runKey;
        $otherDonorTitle = 'Nasi DonorB Filter '.$runKey;
        $otherCatTitle = 'Nasi Buah Filter '.$runKey;

        $this->createFoodPost($donorA, $catKarbo, ['judul' => $matchingTitle, 'status' => FoodPostStatus::Tersedia]);
        $this->createFoodPost($donorA, $catKarbo, ['judul' => $habisTitle, 'status' => FoodPostStatus::Habis, 'sisa_porsi' => 0]);
        $this->createFoodPost($donorA, $catKarbo, ['judul' => $expiredTitle, 'status' => FoodPostStatus::Kedaluwarsa, 'batas_konsumsi' => now()->subHour()]);
        $this->createFoodPost($donorA, $catKarbo, ['judul' => $withdrawnTitle, 'status' => FoodPostStatus::Ditarik, 'alasan_penarikan' => 'Filter test', 'ditarik_at' => now(), 'ditarik_oleh' => $admin->id]);
        $this->createFoodPost($donorB, $catKarbo, ['judul' => $otherDonorTitle, 'status' => FoodPostStatus::Tersedia]);
        $this->createFoodPost($donorA, $catBuah, ['judul' => $otherCatTitle, 'status' => FoodPostStatus::Tersedia]);

        $this->browse(function (Browser $browser) use ($admin, $donorA, $catKarbo, $runKey, $matchingTitle, $habisTitle, $expiredTitle, $withdrawnTitle, $otherDonorTitle, $otherCatTitle): void {
            $this->authenticateAdmin($browser, $admin);

            $browser->visit('/admin/food-posts')
                ->pause($this->stepDelayMs())
                ->type('q', 'Nasi')
                ->select('status', FoodPostStatus::Tersedia->value)
                ->select('donor_id', (string) $donorA->id)
                ->select('category_id', (string) $catKarbo->id)
                ->pause($this->stepDelayMs())
                ->click('@apply-filter-button')
                ->waitForText($matchingTitle)
                ->pause($this->stepDelayMs())
                ->assertSee($matchingTitle)
                ->assertDontSee($habisTitle)
                ->assertDontSee($expiredTitle)
                ->assertDontSee($withdrawnTitle)
                ->assertDontSee($otherDonorTitle)
                ->assertDontSee($otherCatTitle);

            // Empty state untuk pencarian tanpa hasil
            $browser->clear('q')
                ->type('q', 'TidakAdaMenu-'.$runKey)
                ->pause($this->stepDelayMs())
                ->click('@apply-filter-button')
                ->waitFor('@admin-food-posts-empty')
                ->pause($this->stepDelayMs())
                ->assertSee('Tidak ada postingan makanan');
        });
    }

    /**
     * TC-25-03: Detail postingan menampilkan informasi lengkap dan ringkasan klaim per status.
     */
    public function test_tc_25_03_detail_postingan_menampilkan_data_lengkap_dan_ringkasan_klaim(): void
    {
        $admin = $this->suiteAdmin();
        [, $donor] = $this->createDonor('Katering Detail');
        [, $recipient1] = $this->createRecipient('Panti Detail 1');
        [, $recipient2] = $this->createRecipient('Panti Detail 2');
        $category = $this->createCategory('Protein');

        $title = 'Nasi Box Detail '.$this->uniqueToken('dtl');
        $post = $this->createFoodPost($donor, $category, [
            'judul' => $title,
            'deskripsi' => 'Deskripsi lengkap uji detail PBI-25.',
            'lokasi_penjemputan' => 'Lobby Utama Katering Detail',
            'catatan_kurir' => 'Ambil lewat resepsionis lantai 1.',
            'jumlah_porsi' => 15,
            'sisa_porsi' => 10,
        ]);

        $this->createClaim($post, $recipient1, 'pending', 2);
        $this->createClaim($post, $recipient2, 'completed', 3);

        $this->browse(function (Browser $browser) use ($admin, $donor, $post, $title): void {
            $this->authenticateAdmin($browser, $admin);

            $browser->visit('/admin/food-posts')
                ->pause($this->stepDelayMs())
                ->type('q', $title)
                ->click('@apply-filter-button')
                ->waitFor('@detail-post-'.$post->id)
                ->pause($this->stepDelayMs())
                ->click('@detail-post-'.$post->id)
                ->waitForLocation('/admin/food-posts/'.$post->id)
                ->pause($this->stepDelayMs())
                ->assertSee($title)
                ->assertSee('Deskripsi lengkap uji detail PBI-25.')
                ->assertSee('Lobby Utama Katering Detail')
                ->assertSee('Ambil lewat resepsionis lantai 1.')
                ->assertSee($donor->nama_usaha)
                ->assertSeeIn('@claim-summary-total', '2')
                ->assertSeeIn('@claim-summary-menunggu', '1')
                ->assertSeeIn('@claim-summary-disetujui', '0')
                ->assertSeeIn('@claim-summary-selesai', '1')
                ->assertSeeIn('@claim-summary-ditolak', '0')
                ->pause($this->stepDelayMs());
        });
    }

    /**
     * TC-25-04: Administrator menarik postingan tersedia tanpa klaim via modal konfirmasi.
     */
    public function test_tc_25_04_administrator_menarik_postingan_tersedia_tanpa_klaim(): void
    {
        $admin = $this->suiteAdmin();
        [$donorUser, $donor] = $this->createDonor('Resto Tarik');
        $category = $this->createCategory('Karbo');

        $title = 'Nasi Ayam Box '.$this->uniqueToken('wdr');
        $post = $this->createFoodPost($donor, $category, ['judul' => $title]);
        $reason = 'Foto tidak sesuai dengan makanan yang dijelaskan';

        $this->browse(function (Browser $browser) use ($admin, $post, $reason): void {
            $this->authenticateAdmin($browser, $admin);

            $browser->visit('/admin/food-posts/'.$post->id)
                ->waitFor('@open-withdraw-modal')
                ->pause($this->stepDelayMs())
                ->click('@open-withdraw-modal')
                ->waitFor('@withdraw-modal')
                ->pause($this->stepDelayMs())
                ->type('@withdraw-reason-input', $reason)
                ->pause($this->stepDelayMs())
                ->click('@confirm-withdraw-button')
                ->waitForText('Postingan makanan berhasil ditarik dari katalog.')
                ->pause($this->stepDelayMs())
                ->assertSeeIn('@post-status-badge', 'Ditarik')
                ->assertSeeIn('@withdrawal-info-card', $reason)
                ->assertMissing('@open-withdraw-modal');
        });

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
    }

    /**
     * TC-25-05: Menarik postingan dengan klaim pending menolak klaim & mengirim notifikasi ke Donor dan Penerima.
     */
    public function test_tc_25_05_menarik_postingan_yang_memiliki_klaim_pending(): void
    {
        $admin = $this->suiteAdmin();
        [$donorUser, $donor] = $this->createDonor('Resto Pending');
        [$recipientUser, $recipient] = $this->createRecipient('Panti Pending');
        $category = $this->createCategory('Protein');

        $title = 'Ayam Bakar Pending '.$this->uniqueToken('pnd');
        $post = $this->createFoodPost($donor, $category, ['judul' => $title]);
        $claim = $this->createClaim($post, $recipient, 'pending', 2);
        $reason = 'Informasi porsi tidak sesuai kondisi asli';

        $this->browse(function (Browser $browser) use ($admin, $post, $reason): void {
            $this->authenticateAdmin($browser, $admin);

            $browser->visit('/admin/food-posts/'.$post->id)
                ->waitFor('@open-withdraw-modal')
                ->pause($this->stepDelayMs())
                ->click('@open-withdraw-modal')
                ->waitFor('@withdraw-modal')
                ->pause($this->stepDelayMs())
                ->type('@withdraw-reason-input', $reason)
                ->pause($this->stepDelayMs())
                ->click('@confirm-withdraw-button')
                ->waitForText('Postingan makanan berhasil ditarik dari katalog.')
                ->pause($this->stepDelayMs())
                ->assertSeeIn('@claim-summary-ditolak', '1')
                ->assertSeeIn('@claim-summary-menunggu', '0');
        });

        $this->assertSame(FoodPostStatus::Ditarik, $post->fresh()->status);
        $this->assertSame('rejected', $claim->fresh()->status);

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

    /**
     * TC-25-06: Postingan ditarik hilang dari katalog Penerima, tampil read-only di Donor, & link notifikasi akurat.
     * Memerlukan pergantian sesi karena menguji role Penerima dan Donor secara bergantian.
     */
    public function test_tc_25_06_postingan_ditarik_hilang_dari_katalog_dan_tampil_ditarik_pada_donor(): void
    {
        $admin = $this->suiteAdmin();
        [$donorUser, $donor] = $this->createDonor('Resto Dampak');
        [$recipientUser, $recipient] = $this->createRecipient('Panti Dampak');
        [$otherRecipientUser] = $this->createRecipient('Panti Katalog');
        $category = $this->createCategory('Karbo');

        $title = 'Nasi Dampak '.$this->uniqueToken('imp');
        $post = $this->createFoodPost($donor, $category, ['judul' => $title]);
        $this->createClaim($post, $recipient, 'pending', 2);
        $reason = 'Kualitas foto tidak valid untuk katalog';

        app(FoodPostWithdrawalService::class)->withdraw($post, $admin, $reason);

        $donorNotif = InAppNotification::where('user_id', $donorUser->id)
            ->where('judul', 'Postingan Ditarik')
            ->latest('id')
            ->firstOrFail();

        $recipientNotif = InAppNotification::where('user_id', $recipientUser->id)
            ->where('judul', 'Klaim Ditolak')
            ->latest('id')
            ->firstOrFail();

        $claimCountBefore = Claim::where('post_id', $post->id)->count();

        $this->browse(function (Browser $browser) use ($otherRecipientUser, $recipientUser, $donorUser, $post, $title, $reason, $donorNotif, $recipientNotif): void {
            // 1. Penerima lain membuka katalog -> postingan tidak tampil & tombol klaim tidak ada
            $this->switchUser($browser, $otherRecipientUser, '/dashboard/penerima');
            $browser->visit('/penerima/katalog?q='.urlencode($title))
                ->pause($this->stepDelayMs())
                ->assertMissing('@food-post-'.$post->id)
                ->assertMissing('@claim-toggle-'.$post->id)
                ->assertSee('Belum ada makanan');

            // 2. Kirim POST klaim langsung ke /recipient/food-posts/{id}/claims -> ditolak
            $claimAction = url('/recipient/food-posts/'.$post->id.'/claims');
            $browser->script(sprintf(
                "const f=document.createElement('form');f.method='POST';f.action=%s;"
                ."const t=document.createElement('input');t.type='hidden';t.name='_token';t.value=document.querySelector('meta[name=\"csrf-token\"]').content;f.appendChild(t);"
                ."const p=document.createElement('input');p.type='hidden';p.name='jumlah_porsi';p.value='1';f.appendChild(p);"
                .'document.body.appendChild(f);f.submit();',
                json_encode($claimAction)
            ));
            $browser->waitForLocation('/penerima/katalog')
                ->pause($this->stepDelayMs())
                ->assertPathIs('/penerima/katalog');

            // 3. Penerima terdampak membuka lonceng notifikasi -> mengarah ke Klaim Saya
            $this->switchUser($browser, $recipientUser, '/dashboard/penerima');
            $browser->visit('/dashboard/penerima')
                ->pause($this->stepDelayMs())
                ->click('@notification-bell button')
                ->waitFor('@header-open-notification-'.$recipientNotif->id)
                ->pause($this->stepDelayMs())
                ->click('@header-open-notification-'.$recipientNotif->id)
                ->waitForLocation('/recipient/claims')
                ->pause($this->stepDelayMs())
                ->assertPathIs('/recipient/claims');

            // 3. Donor membuka Posting Makanan -> badge Ditarik + alasan (hanya baca) + notifikasi mengarah ke Posting Makanan
            $this->switchUser($browser, $donorUser, '/dashboard/donor');
            $browser->visit('/donor/food-posts')
                ->pause($this->stepDelayMs())
                ->assertSee($title)
                ->assertSee('Ditarik')
                ->assertSeeIn('@donor-withdrawal-reason-'.$post->id, $reason)
                ->assertSee('Hanya baca')
                ->assertMissing('a[href$="/donor/food-posts/'.$post->id.'/edit"]')
                ->visit('/dashboard/donor')
                ->pause($this->stepDelayMs())
                ->click('@notification-bell button')
                ->waitFor('@header-open-notification-'.$donorNotif->id)
                ->pause($this->stepDelayMs())
                ->click('@header-open-notification-'.$donorNotif->id)
                ->waitForLocation('/donor/food-posts')
                ->pause($this->stepDelayMs())
                ->assertPathIs('/donor/food-posts');
        });

        $this->assertSame($claimCountBefore, Claim::where('post_id', $post->id)->count());
    }

    /**
     * TC-25-07: Alasan penarikan kosong ditolak, modal otomatis terbuka kembali dengan pesan error.
     */
    public function test_tc_25_07_alasan_penarikan_tidak_diisi(): void
    {
        $admin = $this->suiteAdmin();
        [$donorUser, $donor] = $this->createDonor('Resto Kosong');
        $category = $this->createCategory('Karbo');

        $post = $this->createFoodPost($donor, $category, ['judul' => 'Nasi Validasi '.$this->uniqueToken('val')]);
        $notifCountBefore = InAppNotification::where('user_id', $donorUser->id)->count();

        $this->browse(function (Browser $browser) use ($admin, $post): void {
            $this->authenticateAdmin($browser, $admin);

            $browser->visit('/admin/food-posts/'.$post->id)
                ->waitFor('@open-withdraw-modal')
                ->pause($this->stepDelayMs())
                ->click('@open-withdraw-modal')
                ->waitFor('@withdraw-modal')
                ->pause($this->stepDelayMs())
                ->clear('@withdraw-reason-input')
                ->click('@confirm-withdraw-button')
                ->waitFor('@withdraw-reason-error')
                ->pause($this->stepDelayMs())
                ->assertVisible('@withdraw-modal')
                ->assertSeeIn('@withdraw-reason-error', 'Alasan penarikan wajib diisi.');
        });

        $post->refresh();
        $this->assertSame(FoodPostStatus::Tersedia, $post->status);
        $this->assertNull($post->alasan_penarikan);
        $this->assertNull($post->ditarik_at);
        $this->assertSame($notifCountBefore, InAppNotification::where('user_id', $donorUser->id)->count());
    }

    /**
     * TC-25-08: Postingan dengan klaim approved tidak menampilkan tombol Tarik & menolak permintaan langsung.
     */
    public function test_tc_25_08_postingan_memiliki_klaim_approved(): void
    {
        $admin = $this->suiteAdmin();
        [$donorUser, $donor] = $this->createDonor('Resto Approved');
        [, $recipient] = $this->createRecipient('Panti Approved');
        $category = $this->createCategory('Protein');

        $post = $this->createFoodPost($donor, $category, ['judul' => 'Rendang Approved '.$this->uniqueToken('app')]);
        $claim = $this->createClaim($post, $recipient, 'approved', 2);
        $notifCountBefore = InAppNotification::where('user_id', $donorUser->id)->count();

        $this->browse(function (Browser $browser) use ($admin, $post): void {
            $this->authenticateAdmin($browser, $admin);

            $browser->visit('/admin/food-posts/'.$post->id)
                ->waitFor('@withdraw-blocked-approved')
                ->pause($this->stepDelayMs())
                ->assertMissing('@open-withdraw-modal')
                ->assertSee('Postingan tidak dapat ditarik karena sudah memiliki klaim yang disetujui.');

            // Simulasi kirim POST langsung via form injection
            $action = url('/admin/food-posts/'.$post->id.'/withdraw');
            $browser->script(sprintf(
                "const f=document.createElement('form');f.method='POST';f.action=%s;"
                ."const t=document.createElement('input');t.type='hidden';t.name='_token';t.value=document.querySelector('meta[name=\"csrf-token\"]').content;f.appendChild(t);"
                ."const r=document.createElement('input');r.type='hidden';r.name='alasan_penarikan';r.value='Coba tarik paksa';f.appendChild(r);"
                .'document.body.appendChild(f);f.submit();',
                json_encode($action)
            ));

            $browser->waitFor('@flash-error')
                ->pause($this->stepDelayMs())
                ->assertSeeIn('@flash-error', 'Postingan tidak dapat ditarik karena sudah memiliki klaim yang disetujui.');
        });

        $this->assertSame(FoodPostStatus::Tersedia, $post->fresh()->status);
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertSame($notifCountBefore, InAppNotification::where('user_id', $donorUser->id)->count());
    }

    /**
     * TC-25-09: Postingan kedaluwarsa atau sudah ditarik menolak penarikan ulang.
     */
    public function test_tc_25_09_postingan_sudah_kedaluwarsa_atau_sudah_ditarik(): void
    {
        $admin = $this->suiteAdmin();
        [$donorUser, $donor] = $this->createDonor('Resto Expired');
        $category = $this->createCategory('Buah');

        $expiredPost = $this->createFoodPost($donor, $category, [
            'judul' => 'Buah Expired '.$this->uniqueToken('exp'),
            'status' => FoodPostStatus::Kedaluwarsa,
            'batas_konsumsi' => now()->subHours(2),
        ]);

        $withdrawnAt = now()->subHours(3)->startOfSecond();
        $withdrawnPost = $this->createFoodPost($donor, $category, [
            'judul' => 'Makanan Ditarik '.$this->uniqueToken('alr'),
            'status' => FoodPostStatus::Ditarik,
            'alasan_penarikan' => 'Alasan awal tetap terjaga',
            'ditarik_at' => $withdrawnAt,
            'ditarik_oleh' => $admin->id,
        ]);

        $notifCountBefore = InAppNotification::where('user_id', $donorUser->id)->count();

        $this->browse(function (Browser $browser) use ($admin, $expiredPost, $withdrawnPost): void {
            $this->authenticateAdmin($browser, $admin);

            foreach ([$expiredPost, $withdrawnPost] as $targetPost) {
                $browser->visit('/admin/food-posts/'.$targetPost->id)
                    ->pause($this->stepDelayMs())
                    ->assertMissing('@open-withdraw-modal');

                $action = url('/admin/food-posts/'.$targetPost->id.'/withdraw');
                $browser->script(sprintf(
                    "const f=document.createElement('form');f.method='POST';f.action=%s;"
                    ."const t=document.createElement('input');t.type='hidden';t.name='_token';t.value=document.querySelector('meta[name=\"csrf-token\"]').content;f.appendChild(t);"
                    ."const r=document.createElement('input');r.type='hidden';r.name='alasan_penarikan';r.value='Coba tarik ulang';f.appendChild(r);"
                    .'document.body.appendChild(f);f.submit();',
                    json_encode($action)
                ));

                $browser->waitFor('@flash-error')
                    ->pause($this->stepDelayMs());
            }
        });

        $this->assertSame(FoodPostStatus::Kedaluwarsa, $expiredPost->fresh()->status);
        $this->assertNull($expiredPost->fresh()->alasan_penarikan);
        $this->assertSame(FoodPostStatus::Ditarik, $withdrawnPost->fresh()->status);
        $this->assertSame('Alasan awal tetap terjaga', $withdrawnPost->fresh()->alasan_penarikan);
        $this->assertSame($notifCountBefore, InAppNotification::where('user_id', $donorUser->id)->count());
    }

    /**
     * TC-25-10: Donor dan Penerima yang mengakses halaman Administrator ditolak dengan 403.
     * Memerlukan pergantian sesi karena menguji role Donor dan Penerima secara bergantian.
     */
    public function test_tc_25_10_pengguna_bukan_administrator_ditolak_403(): void
    {
        [$donorUser, $donor] = $this->createDonor('Resto 403');
        [$recipientUser, $recipient] = $this->createRecipient('Panti 403');
        $category = $this->createCategory('Karbo');
        $post = $this->createFoodPost($donor, $category, ['judul' => 'Post 403 '.$this->uniqueToken('acl')]);
        $claim = $this->createClaim($post, $recipient, 'pending', 1);
        $donorNotifBefore = InAppNotification::where('user_id', $donorUser->id)->count();
        $recipientNotifBefore = InAppNotification::where('user_id', $recipientUser->id)->count();

        $this->browse(function (Browser $browser) use ($donorUser, $recipientUser, $post): void {
            $withdrawAction = url('/admin/food-posts/'.$post->id.'/withdraw');

            // 1. Donor mengakses GET index, GET show, dan POST withdraw -> 403
            $this->switchUser($browser, $donorUser, '/dashboard/donor');
            $browser->visit('/admin/food-posts')
                ->pause($this->stepDelayMs())
                ->assertSee('403')
                ->visit('/admin/food-posts/'.$post->id)
                ->pause($this->stepDelayMs())
                ->assertSee('403')
                ->visit('/dashboard/donor');
            $browser->script(sprintf(
                "const f=document.createElement('form');f.method='POST';f.action=%s;"
                ."const t=document.createElement('input');t.type='hidden';t.name='_token';t.value=document.querySelector('meta[name=\"csrf-token\"]').content;f.appendChild(t);"
                ."const r=document.createElement('input');r.type='hidden';r.name='alasan_penarikan';r.value='Upaya ilegal donor';f.appendChild(r);"
                .'document.body.appendChild(f);f.submit();',
                json_encode($withdrawAction)
            ));
            $browser->waitForText('403')
                ->pause($this->stepDelayMs());

            // 2. Penerima mengakses GET index, GET show, dan POST withdraw -> 403
            $this->switchUser($browser, $recipientUser, '/dashboard/penerima');
            $browser->visit('/admin/food-posts')
                ->pause($this->stepDelayMs())
                ->assertSee('403')
                ->visit('/admin/food-posts/'.$post->id)
                ->pause($this->stepDelayMs())
                ->assertSee('403')
                ->visit('/dashboard/penerima');
            $browser->script(sprintf(
                "const f=document.createElement('form');f.method='POST';f.action=%s;"
                ."const t=document.createElement('input');t.type='hidden';t.name='_token';t.value=document.querySelector('meta[name=\"csrf-token\"]').content;f.appendChild(t);"
                ."const r=document.createElement('input');r.type='hidden';r.name='alasan_penarikan';r.value='Upaya ilegal penerima';f.appendChild(r);"
                .'document.body.appendChild(f);f.submit();',
                json_encode($withdrawAction)
            ));
            $browser->waitForText('403')
                ->pause($this->stepDelayMs())
                ->logout();
        });

        $this->assertSame(FoodPostStatus::Tersedia, $post->fresh()->status);
        $this->assertSame('pending', $claim->fresh()->status);
        $this->assertSame($donorNotifBefore, InAppNotification::where('user_id', $donorUser->id)->count());
        $this->assertSame($recipientNotifBefore, InAppNotification::where('user_id', $recipientUser->id)->count());
    }

    /**
     * TC-25-11: Simulasi kegagalan di tengah transaksi melakukan rollback menyeluruh.
     */
    public function test_tc_25_11_penyimpanan_gagal_di_tengah_proses_rollback(): void
    {
        $admin = $this->suiteAdmin();
        [$donorUser, $donor] = $this->createDonor('Resto Rollback');
        [, $recipient] = $this->createRecipient('Panti Rollback');
        $category = $this->createCategory('Protein');

        $post = $this->createFoodPost($donor, $category, ['judul' => 'Post Rollback '.$this->uniqueToken('rbk')]);
        $claim = $this->createClaim($post, $recipient, 'pending', 2);
        $notifCountBefore = InAppNotification::where('user_id', $donorUser->id)->count();

        InAppNotification::creating(function (): void {
            throw new RuntimeException('Simulasi error di tengah transaksi PBI-25');
        });

        try {
            $caught = false;

            try {
                app(FoodPostWithdrawalService::class)->withdraw($post, $admin, 'Alasan valid uji rollback');
            } catch (RuntimeException $e) {
                $caught = true;
            }

            $this->assertTrue($caught, 'RuntimeException harus dilempar agar transaksi di-rollback.');
        } finally {
            InAppNotification::flushEventListeners();
        }

        $post->refresh();
        $this->assertSame(FoodPostStatus::Tersedia, $post->status);
        $this->assertNull($post->alasan_penarikan);
        $this->assertNull($post->ditarik_at);
        $this->assertNull($post->ditarik_oleh);
        $this->assertSame('pending', $claim->fresh()->status);
        $this->assertSame($notifCountBefore, InAppNotification::where('user_id', $donorUser->id)->count());
    }

    /**
     * Pada run full suite, Administrator login lewat form UI 1 kali di awal;
     * TC Administrator berikutnya dan run satuan langsung memakai loginAs().
     */
    private function authenticateAdmin(Browser $browser, User $admin): void
    {
        if (! $this->isSingleTestRun() && ! self::$adminLoggedInViaUi) {
            $this->loginViaUi($browser, $admin, '/dashboard/admin');
            self::$adminLoggedInViaUi = true;

            return;
        }

        $browser->loginAs($admin);
    }

    /**
     * Untuk TC yang memang berganti role (Donor / Penerima):
     * pakai form login UI pada full suite agar pergantian role terlihat jelas,
     * atau loginAs() cepat bila dijalankan satu TC saja.
     */
    private function switchUser(Browser $browser, User $user, string $expectedPath): void
    {
        if ($this->isSingleTestRun()) {
            $browser->loginAs($user);

            return;
        }

        $this->loginViaUi($browser, $user, $expectedPath);
    }

    private function loginViaUi(Browser $browser, User $user, string $expectedPath): void
    {
        $browser->logout()
            ->visit('/login')
            ->pause($this->stepDelayMs())
            ->type('@login-email', $user->email)
            ->type('@login-password', self::TEST_PASSWORD)
            ->pause($this->stepDelayMs())
            ->press('@login-submit')
            ->waitForLocation($expectedPath)
            ->pause($this->stepDelayMs());
    }

    private function suiteAdmin(): User
    {
        if (self::$suiteAdmin !== null) {
            return self::$suiteAdmin;
        }

        return self::$suiteAdmin = User::factory()->create([
            'email' => $this->uniqueEmail('admin'),
            'password' => Hash::make(self::TEST_PASSWORD),
            'role' => Role::Administrator,
            'status_akun' => AccountStatus::Aktif,
        ]);
    }

    /**
     * @return array{0: User, 1: DonorProfile}
     */
    private function createDonor(string $label): array
    {
        $token = $this->uniqueToken('dnr');
        $user = User::factory()->create([
            'email' => $token.'@example.com',
            'password' => Hash::make(self::TEST_PASSWORD),
            'role' => Role::Donor,
            'status_akun' => AccountStatus::Aktif,
        ]);

        $profile = DonorProfile::create([
            'user_id' => $user->id,
            'nama_usaha' => $label.' '.$token,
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
    private function createRecipient(string $label): array
    {
        $token = $this->uniqueToken('rcp');
        $user = User::factory()->create([
            'email' => $token.'@example.com',
            'password' => Hash::make(self::TEST_PASSWORD),
            'role' => Role::Penerima,
            'status_akun' => AccountStatus::Aktif,
        ]);

        $profile = RecipientProfile::create([
            'user_id' => $user->id,
            'nama_lembaga' => $label.' '.$token,
            'jenis_lembaga' => 'Panti Asuhan',
            'alamat' => 'Jl. Penerima No. 2, Bandung',
            'lat' => -6.9175,
            'lng' => 107.6191,
        ]);

        return [$user, $profile];
    }

    private function createCategory(string $label): FoodCategory
    {
        return FoodCategory::create([
            'nama_kategori' => $label.' '.$this->uniqueToken('cat'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createFoodPost(DonorProfile $donor, FoodCategory $category, array $overrides = []): FoodPost
    {
        return FoodPost::create(array_merge([
            'judul' => 'Makanan '.$this->uniqueToken('post'),
            'deskripsi' => 'Makanan siap santap.',
            'foto' => 'seed/placeholder.webp',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'lokasi_penjemputan' => $donor->nama_usaha,
            'alamat' => $donor->alamat,
            'catatan_kurir' => null,
            'lat' => $donor->lat,
            'lng' => $donor->lng,
            'batas_konsumsi' => now()->addHours(8),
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
