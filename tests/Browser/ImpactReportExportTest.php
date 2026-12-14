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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI-17 browser coverage: the Excel export control must be visible and point
 * at the correct role-scoped endpoint on both dashboards.
 *
 * Actual .xlsx byte content and role isolation are asserted in the feature
 * tests (DonorImpactExportTest, AdminImpactExportTest, Pbi17...AcceptanceTest).
 */
class ImpactReportExportTest extends DuskTestCase
{
    private static int $seq = 0;

    private function uniqueEmail(string $prefix): string
    {
        self::$seq++;

        return sprintf('%s-%d-%d-%s@example.test', strtolower($prefix), time(), self::$seq, strtolower(Str::random(4)));
    }

    /**
     * TC-17-03 (Donor): Tombol ekspor terlihat dan mengarah ke endpoint ekspor Donor.
     */
    public function test_donor_dashboard_shows_export_button_targeting_donor_export_endpoint(): void
    {
        [$donorUser, $donor] = $this->createDonor('Resto Ekspor Browser');
        [, $recipient] = $this->createRecipient('Panti Ekspor Browser');
        $category = FoodCategory::create(['nama_kategori' => 'Ekspor Browser '.Str::random(6)]);

        $this->createCompletedClaim(
            $this->createFoodPost($donor, $category, 'Makanan Ekspor Browser', 20),
            $recipient,
            10,
        );

        $this->browse(function (Browser $browser) use ($donorUser) {
            $browser->loginAs($donorUser)
                ->visit('/dashboard/donor')
                ->pause(800)
                ->assertPresent('@export-excel-button')
                ->assertVisible('@export-excel-button')
                ->assertSeeIn('@export-excel-button', 'Export Excel')
                ->assertAttributeContains('@export-excel-button', 'href', '/donor/export')
                ->logout();
        });
    }

    /**
     * TC-17-03 (Administrator): Tombol ekspor terlihat dan mengarah ke endpoint ekspor Administrator.
     */
    public function test_admin_dashboard_shows_export_button_targeting_admin_export_endpoint(): void
    {
        $admin = $this->createAdmin('Admin Ekspor Browser');

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit('/dashboard/admin')
                ->pause(800)
                ->assertPresent('@export-excel-button')
                ->assertVisible('@export-excel-button')
                ->assertSeeIn('@export-excel-button', 'Export Excel')
                ->assertAttributeContains('@export-excel-button', 'href', '/admin/export')
                ->logout();
        });
    }

    private function createAdmin(string $name): User
    {
        return User::factory()->create([
            'nama' => $name,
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
        $namaUsaha = $namaUsaha.' '.Str::random(6);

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
        $namaLembaga = $namaLembaga.' '.Str::random(6);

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
            'deskripsi' => 'Makanan siap konsumsi untuk pengujian browser PBI-17.',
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

    private function createCompletedClaim(FoodPost $post, RecipientProfile $recipient, int $porsi): Claim
    {
        $completed = Carbon::now()->subDay();

        return Claim::create([
            'post_id' => $post->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => $porsi,
            'status' => 'completed',
            'metode_pengambilan' => Claim::METHOD_AMBIL_SENDIRI,
            'kode_verifikasi' => '123456',
            'tanggal_klaim' => $completed->copy()->startOfDay(),
            'approved_at' => $completed->copy()->subHour(),
            'completed_at' => $completed,
        ]);
    }
}
