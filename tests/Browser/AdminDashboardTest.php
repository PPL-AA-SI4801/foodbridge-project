<?php

namespace Tests\Browser;

use App\Enums\AccountStatus;
use App\Enums\FoodPostStatus;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\DonorProfile;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use App\Models\RecipientProfile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class AdminDashboardTest extends DuskTestCase
{
    private static bool $migrated = false;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        if (! self::$migrated) {
            Artisan::call('migrate:fresh');
            self::$migrated = true;
        }
    }

    private function uniqueEmail(string $prefix): string
    {
        self::$seq++;

        return sprintf('%s-%d-%d-%s@example.com', strtolower($prefix), time(), self::$seq, strtolower(Str::random(4)));
    }

    /**
     * TC-16-04: Dashboard Administrator menampilkan empty state ketika belum ada klaim penyaluran yang selesai.
     */
    public function test_administrator_dashboard_displays_empty_state_when_no_completed_claims_exist(): void
    {
        $admin = $this->createAdmin();

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->logout()
                ->visit('/login')
                ->pause(500)
                ->type('@login-email', $admin->email)
                ->pause(300)
                ->type('@login-password', 'Password123!')
                ->pause(400)
                ->press('@login-submit')
                ->waitForLocation('/dashboard/admin')
                ->pause(1000)
                ->assertSee('Dashboard Dampak & Operasional FoodBridge')
                ->assertSeeIn('@kpi-total-portions-value', '0')
                ->assertPresent('@dashboard-empty-state')
                ->assertSee('Belum ada data penyaluran makanan')
                ->assertSee('Belum ada riwayat penyaluran selesai yang tercatat pada periode ini.')
                ->pause(1000);
        });
    }

    /**
     * TC-16-01: Administrator login melalui GUI dan melihat ringkasan dampak penyaluran seluruh platform (total porsi tersalurkan, Donor aktif, Penerima aktif, dan grafik).
     */
    public function test_administrator_can_view_platform_impact_dashboard(): void
    {
        $admin = User::where('role', Role::Administrator)->firstOrFail();

        [, $donorOne] = $this->createDonor('Resto Berkah Nusantara');
        [, $donorTwo] = $this->createDonor('Katering Harapan Jaya');

        [, $recipientOne] = $this->createRecipient('Panti Asuhan Kasih');
        [, $recipientTwo] = $this->createRecipient('Yayasan Peduli Sesama');

        $categoryNasi = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk']);
        $categoryRoti = FoodCategory::create(['nama_kategori' => 'Roti & Kue']);

        $postOne = $this->createFoodPost($donorOne, $categoryNasi, 'Nasi Box Ayam Bakar', 40);
        $postTwo = $this->createFoodPost($donorTwo, $categoryRoti, 'Roti Manis Gandum', 50);

        Claim::create([
            'post_id' => $postOne->id,
            'recipient_id' => $recipientOne->id,
            'jumlah_porsi' => 30,
            'status' => 'completed',
            'metode_pengambilan' => 'ambil_sendiri',
            'kode_verifikasi' => '123456',
            'tanggal_klaim' => Carbon::parse('2026-11-12'),
            'approved_at' => Carbon::parse('2026-11-12 08:30:00'),
            'completed_at' => Carbon::parse('2026-11-12 09:30:00'),
        ]);

        Claim::create([
            'post_id' => $postTwo->id,
            'recipient_id' => $recipientTwo->id,
            'jumlah_porsi' => 45,
            'status' => 'completed',
            'metode_pengambilan' => 'kurir_online',
            'tanggal_klaim' => Carbon::parse('2026-11-22'),
            'approved_at' => Carbon::parse('2026-11-22 14:00:00'),
            'completed_at' => Carbon::parse('2026-11-22 16:00:00'),
        ]);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->logout()
                ->visit('/login')
                ->pause(600)
                ->type('@login-email', $admin->email)
                ->pause(400)
                ->type('@login-password', 'Password123!')
                ->pause(500)
                ->press('@login-submit')
                ->waitForLocation('/dashboard/admin')
                ->pause(1200)
                ->assertSee('Dashboard Dampak & Operasional FoodBridge')
                ->assertSeeIn('@kpi-total-portions-value', '75')
                ->assertSeeIn('@kpi-active-donors-value', '2')
                ->assertSeeIn('@kpi-active-recipients-value', '2')
                ->assertSeeIn('@kpi-estimated-beneficiaries-value', '75')
                ->assertSeeIn('@chart-trend-section', '75 porsi')
                ->assertSeeIn('@chart-category-section', 'Nasi & Lauk')
                ->assertSeeIn('@chart-category-section', 'Roti & Kue')
                ->assertSeeIn('@recent-distributions-section', 'Nasi Box Ayam Bakar')
                ->assertSeeIn('@recent-distributions-section', 'Roti Manis Gandum')
                ->pause(1500)
                ->logout();
        });
    }

    /**
     * TC-16-02: Administrator login melalui GUI dan memfilter data dampak penyaluran seluruh platform berdasarkan rentang tanggal dan waktu yang valid.
     */
    public function test_administrator_can_filter_platform_dashboard_by_date_and_time_range(): void
    {
        $admin = User::where('role', Role::Administrator)->firstOrFail();

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->logout()
                ->visit('/login')
                ->pause(600)
                ->type('@login-email', $admin->email)
                ->pause(400)
                ->type('@login-password', 'Password123!')
                ->pause(500)
                ->press('@login-submit')
                ->waitForLocation('/dashboard/admin')
                ->pause(1000);

            $browser->script(
                "document.getElementById('start_datetime').value = '2026-11-20T00:00';".
                "document.getElementById('end_datetime').value = '2026-11-23T23:59';"
            );

            $browser->pause(700)
                ->press('@filter-submit')
                ->waitForLocation('/dashboard/admin')
                ->pause(1500)
                ->assertSeeIn('@kpi-total-portions-value', '45')
                ->assertSeeIn('@recent-distributions-section', 'Roti Manis Gandum')
                ->assertDontSeeIn('@recent-distributions-section', 'Nasi Box Ayam Bakar')
                ->click('@filter-reset')
                ->waitForLocation('/dashboard/admin')
                ->pause(1200)
                ->assertSeeIn('@kpi-total-portions-value', '75')
                ->logout();
        });
    }

    /**
     * TC-16-03 (Negative / Exception): Sistem menolak filter ketika Administrator memasukkan tanggal dan waktu selesai yang lebih awal dari tanggal dan waktu mulai.
     */
    public function test_administrator_dashboard_rejects_invalid_date_and_time_range_filter(): void
    {
        $admin = User::where('role', Role::Administrator)->firstOrFail();

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->logout()
                ->visit('/login')
                ->pause(600)
                ->type('@login-email', $admin->email)
                ->pause(400)
                ->type('@login-password', 'Password123!')
                ->pause(500)
                ->press('@login-submit')
                ->waitForLocation('/dashboard/admin')
                ->pause(1000);

            $browser->script(
                "document.getElementById('start_datetime').value = '2026-11-24T18:00';".
                "document.getElementById('end_datetime').value = '2026-11-20T08:00';"
            );

            $browser->pause(700)
                ->press('@filter-submit')
                ->waitFor('@dashboard-filter-error')
                ->pause(1500)
                ->assertSee('Tanggal dan waktu selesai harus setelah atau sama dengan tanggal dan waktu mulai.')
                ->logout();
        });
    }

    /**
     * TC-16-05: Pengguna selain Administrator ditolak ketika mencoba mengakses halaman Dashboard Administrator.
     */
    public function test_non_administrator_cannot_access_admin_dashboard(): void
    {
        $donor = User::where('role', Role::Donor)->firstOrFail();

        $this->browse(function (Browser $browser) use ($donor) {
            $browser->logout()
                ->visit('/login')
                ->pause(500)
                ->type('@login-email', $donor->email)
                ->pause(300)
                ->type('@login-password', 'Password123!')
                ->pause(400)
                ->press('@login-submit')
                ->waitForLocation('/dashboard/donor')
                ->pause(800)
                ->visit('/dashboard/admin')
                ->pause(1000)
                ->assertSee('403')
                ->logout();
        });
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'nama' => 'Admin Dashboard FoodBridge',
            'email' => $this->uniqueEmail('admin'),
            'password' => Hash::make('Password123!'),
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
            'nama' => $namaUsaha,
            'email' => $this->uniqueEmail('donor'),
            'password' => Hash::make('Password123!'),
            'role' => Role::Donor,
            'status_akun' => AccountStatus::Aktif,
        ]);

        $profile = $user->donorProfile()->create([
            'nama_usaha' => $namaUsaha,
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor No. 1, Jakarta',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);

        return [$user, $profile];
    }

    /**
     * @return array{0: User, 1: RecipientProfile}
     */
    private function createRecipient(string $namaLembaga): array
    {
        $user = User::factory()->create([
            'nama' => $namaLembaga,
            'email' => $this->uniqueEmail('penerima'),
            'password' => Hash::make('Password123!'),
            'role' => Role::Penerima,
            'status_akun' => AccountStatus::Aktif,
        ]);

        $profile = $user->recipientProfile()->create([
            'nama_lembaga' => $namaLembaga,
            'jenis_lembaga' => 'Panti Asuhan',
            'alamat' => 'Jl. Penerima No. 2, Jakarta',
            'lat' => -6.21,
            'lng' => 106.81,
        ]);

        return [$user, $profile];
    }

    private function createFoodPost(DonorProfile $donor, FoodCategory $category, string $judul, int $porsi): FoodPost
    {
        return FoodPost::create([
            'judul' => $judul,
            'deskripsi' => 'Makanan siap konsumsi untuk pengujian dashboard admin.',
            'foto' => 'seed/placeholder.webp',
            'jumlah_porsi' => $porsi,
            'sisa_porsi' => $porsi,
            'alamat' => 'Jl. Donasi No. 10, Jakarta',
            'lat' => -6.2,
            'lng' => 106.8,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donor->id,
            'category_id' => $category->id,
        ]);
    }
}
