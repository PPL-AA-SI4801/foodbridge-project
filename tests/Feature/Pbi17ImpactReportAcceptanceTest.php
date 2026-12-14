<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\FoodPostStatus;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\DonorProfile;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use App\Models\RecipientProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

/**
 * PBI-17 acceptance tests mapped one-to-one to the Jira test case IDs.
 */
#[RequiresPhpExtension('pdo_sqlite')]
class Pbi17ImpactReportAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_tc_17_01_administrator_melihat_ringkasan_dampak_penyaluran_pada_dashboard(): void
    {
        $admin = $this->createUser(Role::Administrator, 'Admin PBI-17');
        [, $donorOne] = $this->createDonor('Resto Donor Satu');
        [, $donorTwo] = $this->createDonor('Resto Donor Dua');
        [, $recipientOne] = $this->createRecipient('Panti Penerima Satu');
        [, $recipientTwo] = $this->createRecipient('Panti Penerima Dua');
        $category = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk']);

        $postOne = $this->createFoodPost($donorOne, $category, 'Nasi Box Donor Satu', 40);
        $postTwo = $this->createFoodPost($donorTwo, $category, 'Nasi Box Donor Dua', 50);

        $this->createClaim($postOne, $recipientOne, 30, '2026-11-12 09:30:00');
        $this->createClaim($postTwo, $recipientTwo, 45, '2026-11-22 16:00:00');
        $this->createClaim($postOne, $recipientTwo, 10, null, 'pending');

        $response = $this->actingAs($admin)->get(route('dashboard.admin'));

        $response->assertOk()
            ->assertViewHas('totalPortionsDistributed', 75)
            ->assertViewHas('completedClaimsCount', 2)
            ->assertViewHas('helpedRecipientsCount', 2)
            ->assertViewHas('estimatedBeneficiaries', 75)
            ->assertViewHas('activeDonorsCount', 2)
            ->assertViewHas('activeRecipientsCount', 2)
            ->assertSee('Export Excel')
            ->assertSee('export-excel-button');
    }

    public function test_tc_17_02_donor_dan_administrator_melihat_data_laporan_dampak_penyaluran(): void
    {
        [$donorUser, $donor] = $this->createDonor('Resto Laporan Donor');
        [, $otherDonor] = $this->createDonor('Resto Laporan Lain');
        [, $recipient] = $this->createRecipient('Panti Laporan');
        $admin = $this->createUser(Role::Administrator, 'Admin Laporan');
        $category = FoodCategory::create(['nama_kategori' => 'Makanan Siap Saji']);

        $this->createClaim(
            $this->createFoodPost($donor, $category, 'Makanan Donor Laporan', 40),
            $recipient,
            25,
            '2026-11-10 10:00:00',
        );
        $this->createClaim(
            $this->createFoodPost($otherDonor, $category, 'Makanan Donor Lain', 40),
            $recipient,
            50,
            '2026-11-11 10:00:00',
        );

        $donorDashboard = $this->actingAs($donorUser)->get(route('dashboard.donor'));
        $donorDashboard->assertOk()
            ->assertViewHas('totalPortionsDistributed', 25)
            ->assertViewHas('completedClaimsCount', 1)
            ->assertViewHas('helpedRecipientsCount', 1)
            ->assertSee('Export Excel')
            ->assertSee('export-excel-button')
            ->assertDontSee('Makanan Donor Lain');

        $adminDashboard = $this->actingAs($admin)->get(route('dashboard.admin'));
        $adminDashboard->assertOk()
            ->assertViewHas('totalPortionsDistributed', 75)
            ->assertViewHas('completedClaimsCount', 2)
            ->assertSee('Export Excel');
    }

    public function test_tc_17_03_donor_dan_administrator_mengekspor_laporan_ke_excel_xlsx(): void
    {
        [$donorUser, $donor] = $this->createDonor('Resto Ekspor TC');
        [, $recipient] = $this->createRecipient('Panti Ekspor TC');
        $admin = $this->createUser(Role::Administrator, 'Admin Ekspor TC');
        $category = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk']);
        $post = $this->createFoodPost($donor, $category, 'Nasi Box Ekspor', 30);
        $this->createClaim($post, $recipient, 20, '2026-11-12 09:30:00');

        $donorResponse = $this->actingAs($donorUser)->get(route('donor.export'));
        $donorResponse->assertOk()
            ->assertDownload('laporan-dampak-donor.xlsx')
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $adminResponse = $this->actingAs($admin)->get(route('admin.export'));
        $adminResponse->assertOk()
            ->assertDownload('laporan-dampak-platform.xlsx')
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_tc_17_04_file_excel_menampilkan_data_penyaluran_sesuai_database(): void
    {
        [$donorUser, $donor] = $this->createDonor('Resto Bukti Isi');
        [, $recipient] = $this->createRecipient('Panti Bukti Isi');
        $category = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk']);
        $post = $this->createFoodPost($donor, $category, 'Nasi Box Bukti Isi', 30);
        $claim = $this->createClaim(
            $post,
            $recipient,
            20,
            '2026-11-12 09:30:00',
            'completed',
            Claim::METHOD_KURIR_ONLINE,
        );

        $response = $this->actingAs($donorUser)->get(route('donor.export'));
        $response->assertOk()->assertDownload('laporan-dampak-donor.xlsx');

        Storage::fake('local');
        Storage::disk('local')->put('pbi17-tc04.xlsx', $response->streamedContent());

        $spreadsheet = IOFactory::load(Storage::disk('local')->path('pbi17-tc04.xlsx'));

        $this->assertSame(['Ringkasan Dampak', 'Detail Penyaluran'], $spreadsheet->getSheetNames());

        $summaryRows = $spreadsheet->getSheet(0)->toArray();
        $totalPortionsRow = collect($summaryRows)->first(
            fn (array $row): bool => ($row[0] ?? null) === 'Total Porsi Tersalurkan'
        );
        $this->assertNotNull($totalPortionsRow);
        $this->assertSame(20, (int) $totalPortionsRow[1]);

        $detailRows = $spreadsheet->getSheet(1)->toArray();
        $this->assertSame('ID Klaim', $detailRows[0][0]);
        $this->assertSame($claim->id, (int) $detailRows[1][0]);
        $this->assertSame('Panti Bukti Isi', $detailRows[1][1]);
        $this->assertSame('Nasi Box Bukti Isi', $detailRows[1][3]);
        $this->assertSame('Nasi & Lauk', $detailRows[1][4]);
        $this->assertSame(20, (int) $detailRows[1][5]);
        $this->assertSame('Kurir Online', $detailRows[1][6]);
        $this->assertSame('12/11/2026 08:30', $detailRows[1][7]);
        $this->assertSame('12/11/2026 09:30', $detailRows[1][8]);
        $this->assertSame('Selesai', $detailRows[1][9]);
    }

    public function test_tc_17_05_sistem_menangani_ekspor_ketika_tidak_terdapat_data_penyaluran(): void
    {
        [$donorUser] = $this->createDonor('Resto Tanpa Data');
        $admin = $this->createUser(Role::Administrator, 'Admin Tanpa Data');

        Excel::spy();

        $this->actingAs($donorUser)
            ->get(route('donor.export'))
            ->assertRedirect(route('dashboard.donor'))
            ->assertSessionHas('error', 'Tidak ada data penyaluran untuk diekspor.');

        $this->actingAs($admin)
            ->get(route('admin.export'))
            ->assertRedirect(route('dashboard.admin'))
            ->assertSessionHas('error', 'Tidak ada data penyaluran untuk diekspor.');

        Excel::shouldNotHaveReceived('download');
    }

    public function test_tc_17_06_pengguna_tidak_dapat_mengakses_atau_mengekspor_di_luar_hak_aksesnya(): void
    {
        [$donorUser, $donor] = $this->createDonor('Resto Akses Terbatas');
        [, $otherDonor] = $this->createDonor('Resto Akses Lain');
        [$recipientUser] = $this->createRecipient('Panti Akses Terbatas');
        $admin = $this->createUser(Role::Administrator, 'Admin Akses Terbatas');
        $category = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk']);

        $this->createClaim(
            $this->createFoodPost($donor, $category, 'Makanan Milik Sendiri', 30),
            $this->createRecipient('Panti Sendiri')[1],
            10,
            '2026-11-10 10:00:00',
        );
        $otherClaim = $this->createClaim(
            $this->createFoodPost($otherDonor, $category, 'Makanan Milik Lain', 30),
            $this->createRecipient('Panti Lain')[1],
            20,
            '2026-11-11 10:00:00',
        );

        // Guest tidak dapat mengakses endpoint ekspor.
        $this->get(route('donor.export'))->assertRedirect(route('login'));
        $this->get(route('admin.export'))->assertRedirect(route('login'));

        // Role yang tidak berhak ditolak di sisi server.
        $this->actingAs($recipientUser)->get(route('donor.export'))->assertForbidden();
        $this->actingAs($admin)->get(route('donor.export'))->assertForbidden();
        $this->actingAs($donorUser)->get(route('admin.export'))->assertForbidden();
        $this->actingAs($recipientUser)->get(route('admin.export'))->assertForbidden();

        // Manipulasi parameter tidak boleh membocorkan data donor lain.
        $response = $this->actingAs($donorUser)->get(route('donor.export', [
            'donor_id' => $otherDonor->id,
            'claim_id' => $otherClaim->id,
        ]));
        $response->assertOk()->assertDownload('laporan-dampak-donor.xlsx');

        Storage::fake('local');
        Storage::disk('local')->put('pbi17-tc06.xlsx', $response->streamedContent());
        $spreadsheet = IOFactory::load(Storage::disk('local')->path('pbi17-tc06.xlsx'));
        $detailRows = $spreadsheet->getSheet(1)->toArray();

        $this->assertSame('Makanan Milik Sendiri', $detailRows[1][3]);
        $this->assertNotContains('Makanan Milik Lain', array_column($detailRows, 3));
    }

    private function createUser(Role $role, string $name): User
    {
        return User::factory()->create([
            'nama' => $name,
            'email' => $role->value.'-'.fake()->unique()->numerify('####').'@example.test',
            'role' => $role,
            'status_akun' => AccountStatus::Aktif,
        ]);
    }

    /**
     * @return array{0: User, 1: DonorProfile}
     */
    private function createDonor(string $namaUsaha): array
    {
        $user = $this->createUser(Role::Donor, $namaUsaha);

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
        $user = $this->createUser(Role::Penerima, $namaLembaga);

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
            'deskripsi' => 'Makanan siap konsumsi untuk pengujian PBI-17.',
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

    private function createClaim(
        FoodPost $post,
        RecipientProfile $recipient,
        int $porsi,
        ?string $completedAt,
        string $status = 'completed',
        string $metode = Claim::METHOD_AMBIL_SENDIRI,
    ): Claim {
        $completed = $completedAt !== null ? Carbon::parse($completedAt) : null;

        return Claim::create([
            'post_id' => $post->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => $porsi,
            'status' => $status,
            'metode_pengambilan' => $metode,
            'kode_verifikasi' => '123456',
            'tanggal_klaim' => $completed?->copy()->startOfDay() ?? Carbon::parse('2026-11-10'),
            'approved_at' => $completed?->copy()->subHour(),
            'completed_at' => $completed,
        ]);
    }
}
