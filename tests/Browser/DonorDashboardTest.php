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

class DonorDashboardTest extends DuskTestCase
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
     * TC-15-04: Dashboard Donor menampilkan kondisi kosong (empty state) ketika Donor belum memiliki klaim penyaluran yang selesai.
     */
    public function test_donor_dashboard_displays_empty_state_when_no_completed_claims_exist(): void
    {
        [$donorA] = $this->createDonor('Resto Berkah Donor A');

        $this->browse(function (Browser $browser) use ($donorA) {
            $browser->logout()
                ->visit('/login')
                ->pause(600)
                ->type('@login-email', $donorA->email)
                ->pause(400)
                ->type('@login-password', 'Password123!')
                ->pause(500)
                ->press('@login-submit')
                ->waitForLocation('/dashboard/donor')
                ->pause(1000)
                ->assertSee('Resto Berkah Donor A')
                ->assertSeeIn('@kpi-total-portions-value', '0')
                ->assertSeeIn('@kpi-helped-recipients-value', '0')
                ->assertPresent('@dashboard-empty-state')
                ->assertSee('Belum ada data penyaluran makanan')
                ->assertSee('Belum ada data penyaluran pada periode tersebut.')
                ->pause(1200)
                ->logout();
        });
    }

    /**
     * TC-15-01: Donor login melalui GUI dan melihat ringkasan dampak penyaluran miliknya secara terisolasi dari data Donor lain.
     */
    public function test_donor_can_view_own_distribution_impact_dashboard(): void
    {
        $donorAProfile = DonorProfile::where('nama_usaha', 'Resto Berkah Donor A')->firstOrFail();
        $donorAUser = $donorAProfile->user;

        [, $donorBProfile] = $this->createDonor('Katering Sejahtera Donor B');

        [, $recipientOne] = $this->createRecipient('Panti Asuhan Kasih');
        [, $recipientTwo] = $this->createRecipient('Yayasan Peduli Sesama');

        $categoryNasi = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk']);
        $categoryRoti = FoodCategory::create(['nama_kategori' => 'Roti & Kue']);

        $postAOne = $this->createFoodPost($donorAProfile, $categoryNasi, 'Nasi Box Ayam Bakar Donor A', 40);
        $postATwo = $this->createFoodPost($donorAProfile, $categoryRoti, 'Roti Gandum Donor A', 30);
        $postBOne = $this->createFoodPost($donorBProfile, $categoryNasi, 'Sembako Donor B', 60);

        Claim::create([
            'post_id' => $postAOne->id,
            'recipient_id' => $recipientOne->id,
            'jumlah_porsi' => 25,
            'status' => 'completed',
            'metode_pengambilan' => 'ambil_sendiri',
            'kode_verifikasi' => '123456',
            'tanggal_klaim' => Carbon::parse('2026-11-10'),
            'approved_at' => Carbon::parse('2026-11-10 09:00:00'),
            'completed_at' => Carbon::parse('2026-11-10 10:00:00'),
        ]);

        Claim::create([
            'post_id' => $postATwo->id,
            'recipient_id' => $recipientTwo->id,
            'jumlah_porsi' => 15,
            'status' => 'completed',
            'metode_pengambilan' => 'kurir_online',
            'tanggal_klaim' => Carbon::parse('2026-11-20'),
            'approved_at' => Carbon::parse('2026-11-20 13:00:00'),
            'completed_at' => Carbon::parse('2026-11-20 14:00:00'),
        ]);

        // Klaim selesai milik Donor B tidak boleh terhitung pada dashboard Donor A
        Claim::create([
            'post_id' => $postBOne->id,
            'recipient_id' => $recipientOne->id,
            'jumlah_porsi' => 50,
            'status' => 'completed',
            'metode_pengambilan' => 'ambil_sendiri',
            'tanggal_klaim' => Carbon::parse('2026-11-20'),
            'approved_at' => Carbon::parse('2026-11-20 11:00:00'),
            'completed_at' => Carbon::parse('2026-11-20 12:00:00'),
        ]);

        $this->browse(function (Browser $browser) use ($donorAUser) {
            $browser->logout()
                ->visit('/login')
                ->pause(600)
                ->type('@login-email', $donorAUser->email)
                ->pause(400)
                ->type('@login-password', 'Password123!')
                ->pause(500)
                ->press('@login-submit')
                ->waitForLocation('/dashboard/donor')
                ->pause(1200)
                ->assertSeeIn('@kpi-total-portions-value', '40')
                ->assertSeeIn('@kpi-helped-recipients-value', '2')
                ->assertSeeIn('@kpi-estimated-beneficiaries-value', '40')
                ->assertSeeIn('@kpi-completed-claims-value', '2')
                ->assertSeeIn('@chart-trend-section', '40 porsi')
                ->assertSeeIn('@chart-category-section', 'Nasi & Lauk')
                ->assertSeeIn('@chart-category-section', 'Roti & Kue')
                ->assertSeeIn('@recent-distributions-section', 'Nasi Box Ayam Bakar Donor A')
                ->assertSeeIn('@recent-distributions-section', 'Roti Gandum Donor A')
                ->assertDontSeeIn('@recent-distributions-section', 'Sembako Donor B')
                ->pause(1500)
                ->logout();
        });
    }

    /**
     * TC-15-02: Donor login melalui GUI dan memfilter data dampak penyaluran pada dashboard berdasarkan rentang tanggal dan waktu yang valid.
     */
    public function test_donor_can_filter_dashboard_impact_by_date_and_time_range(): void
    {
        $donorAUser = DonorProfile::where('nama_usaha', 'Resto Berkah Donor A')->firstOrFail()->user;

        $this->browse(function (Browser $browser) use ($donorAUser) {
            $browser->logout()
                ->visit('/login')
                ->pause(600)
                ->type('@login-email', $donorAUser->email)
                ->pause(400)
                ->type('@login-password', 'Password123!')
                ->pause(500)
                ->press('@login-submit')
                ->waitForLocation('/dashboard/donor')
                ->pause(1000);

            $browser->script(
                "document.getElementById('start_datetime').value = '2026-11-18T00:00';".
                "document.getElementById('end_datetime').value = '2026-11-21T23:59';"
            );

            $browser->pause(700)
                ->press('@filter-submit')
                ->waitForLocation('/dashboard/donor')
                ->pause(1500)
                ->assertSeeIn('@kpi-total-portions-value', '15')
                ->assertSeeIn('@recent-distributions-section', 'Roti Gandum Donor A')
                ->assertDontSeeIn('@recent-distributions-section', 'Nasi Box Ayam Bakar Donor A')
                ->click('@filter-reset')
                ->waitForLocation('/dashboard/donor')
                ->pause(1200)
                ->assertSeeIn('@kpi-total-portions-value', '40')
                ->logout();
        });
    }

    /**
     * TC-15-03 (Negative / Exception): Sistem menolak filter ketika Donor memasukkan tanggal dan waktu selesai yang lebih awal dari tanggal dan waktu mulai.
     */
    public function test_donor_dashboard_rejects_invalid_date_and_time_range_filter(): void
    {
        $donorAUser = DonorProfile::where('nama_usaha', 'Resto Berkah Donor A')->firstOrFail()->user;

        $this->browse(function (Browser $browser) use ($donorAUser) {
            $browser->logout()
                ->visit('/login')
                ->pause(600)
                ->type('@login-email', $donorAUser->email)
                ->pause(400)
                ->type('@login-password', 'Password123!')
                ->pause(500)
                ->press('@login-submit')
                ->waitForLocation('/dashboard/donor')
                ->pause(1000);

            $browser->script(
                "document.getElementById('start_datetime').value = '2026-11-22T15:00';".
                "document.getElementById('end_datetime').value = '2026-11-20T09:00';"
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
     * TC-15-05 (Negative / Exception): Pengguna selain Donor ditolak ketika mengakses Dashboard Donor.
     */
    public function test_non_donor_or_inactive_donor_cannot_access_donor_dashboard(): void
    {
        $recipientUser = User::where('role', Role::Penerima)->firstOrFail();

        $this->browse(function (Browser $browser) use ($recipientUser) {
            $browser->logout()
                ->visit('/login')
                ->pause(600)
                ->type('@login-email', $recipientUser->email)
                ->pause(400)
                ->type('@login-password', 'Password123!')
                ->pause(500)
                ->press('@login-submit')
                ->waitForLocation('/dashboard/penerima')
                ->pause(800)
                ->visit('/dashboard/donor')
                ->pause(1000)
                ->assertSee('403')
                ->logout();
        });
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
            'deskripsi' => 'Makanan siap konsumsi untuk pengujian dashboard donor.',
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
