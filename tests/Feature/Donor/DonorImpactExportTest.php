<?php

namespace Tests\Feature\Donor;

use App\Enums\AccountStatus;
use App\Enums\FoodPostStatus;
use App\Enums\Role;
use App\Exports\ImpactReportExport;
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

#[RequiresPhpExtension('pdo_sqlite')]
class DonorImpactExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_donor_export_only_includes_own_completed_claims(): void
    {
        [$donorUser, $donorProfile] = $this->createDonor('Resto Berkah Donor A');
        [, $otherDonor] = $this->createDonor('Katering Sejahtera Donor B');

        [, $recipientOne] = $this->createRecipient('Panti Asuhan Kasih');
        [, $recipientTwo] = $this->createRecipient('Yayasan Peduli Sesama');

        $categoryNasi = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk']);
        $categoryRoti = FoodCategory::create(['nama_kategori' => 'Roti & Kue']);

        $postAOne = $this->createFoodPost($donorProfile, $categoryNasi, 'Nasi Box Ayam Bakar Donor A', 40);
        $postATwo = $this->createFoodPost($donorProfile, $categoryRoti, 'Roti Gandum Donor A', 30);
        $postBOne = $this->createFoodPost($otherDonor, $categoryNasi, 'Sembako Donor B', 60);

        $claimAOne = $this->createClaim($postAOne, $recipientOne, 25, [
            'completed_at' => Carbon::parse('2026-11-10 10:00:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-10'),
        ]);

        $claimATwo = $this->createClaim($postATwo, $recipientTwo, 15, [
            'completed_at' => Carbon::parse('2026-11-20 14:00:00'),
            'metode_pengambilan' => Claim::METHOD_KURIR_ONLINE,
            'tanggal_klaim' => Carbon::parse('2026-11-20'),
        ]);

        $this->createClaim($postBOne, $recipientOne, 50, [
            'completed_at' => Carbon::parse('2026-11-20 12:00:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-20'),
        ]);

        $this->createClaim($postAOne, $recipientTwo, 10, [
            'status' => 'pending',
            'completed_at' => null,
            'tanggal_klaim' => Carbon::parse('2026-11-23'),
        ]);

        $dashboard = $this->actingAs($donorUser)->get(route('dashboard.donor'));
        $dashboard->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('export-excel-button');

        Excel::fake();

        $response = $this->actingAs($donorUser)->get(route('donor.export'));
        $response->assertOk();

        Excel::assertDownloaded('laporan-dampak-donor.xlsx', function (ImpactReportExport $export) use ($dashboard, $claimAOne, $claimATwo, $donorProfile): bool {
            $summary = $export->summary();
            $sheet = $export->detailSheet();
            $claims = $sheet->query()->get();
            $rows = $claims->map(fn (Claim $claim): array => $sheet->map($claim));

            return $summary['total_portions_distributed'] === 40
                && $summary['completed_claims_count'] === 2
                && $summary['helped_recipients_count'] === 2
                && $summary['estimated_beneficiaries'] === 40
                && $summary['total_portions_distributed'] === $dashboard->viewData('totalPortionsDistributed')
                && $summary['completed_claims_count'] === $dashboard->viewData('completedClaimsCount')
                && $summary['helped_recipients_count'] === $dashboard->viewData('helpedRecipientsCount')
                && $claims->pluck('id')->all() === [$claimATwo->id, $claimAOne->id]
                && $claims->every(fn (Claim $claim): bool => (int) $claim->post->donor_id === $donorProfile->id)
                && $rows->contains(fn (array $row): bool => $row[1] === 'Panti Asuhan Kasih')
                && $rows->contains(fn (array $row): bool => $row[5] === 25)
                && in_array('ID Klaim', $sheet->headings(), true)
                && in_array('Tanggal Persetujuan', $sheet->headings(), true)
                && in_array('Tanggal Penyelesaian', $sheet->headings(), true)
                && in_array('Status Penyaluran', $sheet->headings(), true)
                && $rows->contains(fn (array $row): bool => $row[0] === $claimAOne->id)
                && $rows->contains(fn (array $row): bool => $row[0] === $claimATwo->id)
                && $rows->contains(fn (array $row): bool => $row[7] === '10/11/2026 09:00')
                && $rows->contains(fn (array $row): bool => $row[8] === '10/11/2026 10:00')
                && $rows->every(fn (array $row): bool => $row[9] === 'Selesai')
                && $export->categoryBreakdown() === [
                    ['category' => 'Nasi & Lauk', 'portions' => 25, 'claims' => 1, 'percentage' => 63],
                    ['category' => 'Roti & Kue', 'portions' => 15, 'claims' => 1, 'percentage' => 38],
                ]
                && ! in_array('Donatur Penyalur', $sheet->headings(), true);
        });
    }

    public function test_donor_export_respects_period_filter_and_legacy_completed_at_fallback(): void
    {
        [$donorUser, $donorProfile] = $this->createDonor('Resto Filter Waktu');
        [, $recipient] = $this->createRecipient('Panti Harapan Bangsa');
        $category = FoodCategory::create(['nama_kategori' => 'Makanan Siap Saji']);

        $postEarly = $this->createFoodPost($donorProfile, $category, 'Nasi Kotak Periode Awal', 40);
        $postLate = $this->createFoodPost($donorProfile, $category, 'Nasi Kotak Periode Akhir', 40);
        $postLegacy = $this->createFoodPost($donorProfile, $category, 'Nasi Kotak Data Lama', 40);

        $this->createClaim($postEarly, $recipient, 25, [
            'completed_at' => Carbon::parse('2026-11-10 10:00:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-10'),
        ]);

        $claimLate = $this->createClaim($postLate, $recipient, 15, [
            'completed_at' => Carbon::parse('2026-11-20 14:00:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-20'),
        ]);

        $claimLegacy = $this->createClaim($postLegacy, $recipient, 10, [
            'completed_at' => null,
            'tanggal_klaim' => Carbon::parse('2026-11-19'),
        ]);

        $filters = [
            'start_datetime' => '2026-11-18T00:00',
            'end_datetime' => '2026-11-21T23:59',
        ];

        $dashboard = $this->actingAs($donorUser)->get(route('dashboard.donor', $filters));
        $dashboard->assertOk()
            ->assertSee(route('donor.export', $filters));

        Excel::fake();

        $this->actingAs($donorUser)
            ->get(route('donor.export', $filters))
            ->assertOk();

        Excel::assertDownloaded('laporan-dampak-donor.xlsx', function (ImpactReportExport $export) use ($dashboard, $claimLate, $claimLegacy): bool {
            $summary = $export->summary();
            $claims = $export->detailSheet()->query()->get();

            return $summary['total_portions_distributed'] === 25
                && $summary['completed_claims_count'] === 2
                && $summary['total_portions_distributed'] === $dashboard->viewData('totalPortionsDistributed')
                && $claims->pluck('id')->all() === [$claimLate->id, $claimLegacy->id]
                && $export->categoryBreakdown() === [
                    ['category' => 'Makanan Siap Saji', 'portions' => 25, 'claims' => 2, 'percentage' => 100],
                ];
        });
    }

    public function test_donor_export_endpoint_returns_real_workbook_without_other_donor_data(): void
    {
        [$donorUser, $donorProfile] = $this->createDonor('Donor Ekspor Nyata A');
        [, $otherDonor] = $this->createDonor('Donor Ekspor Nyata B');

        [, $recipient] = $this->createRecipient('Panti Ekspor Nyata');
        $category = FoodCategory::create(['nama_kategori' => 'Makanan Siap Saji']);

        $donorPost = $this->createFoodPost($donorProfile, $category, 'Makanan Donor A', 25);
        $otherPost = $this->createFoodPost($otherDonor, $category, 'Makanan Donor B', 40);

        $this->createClaim($donorPost, $recipient, 12, [
            'completed_at' => Carbon::parse('2026-11-10 10:00:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-10'),
        ]);

        $this->createClaim($otherPost, $recipient, 20, [
            'completed_at' => Carbon::parse('2026-11-11 10:00:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-11'),
        ]);

        $response = $this->actingAs($donorUser)->get(route('donor.export'));

        $response->assertOk()
            ->assertDownload('laporan-dampak-donor.xlsx');

        Storage::fake('local');
        Storage::disk('local')->put('donor-real-export.xlsx', $response->streamedContent());

        $spreadsheet = IOFactory::load(Storage::disk('local')->path('donor-real-export.xlsx'));
        $detailRows = $spreadsheet->getSheet(1)->toArray();

        $this->assertCount(2, $detailRows);
        $this->assertSame('ID Klaim', $detailRows[0][0]);
        $this->assertSame('Makanan Donor A', $detailRows[1][3]);
        $this->assertSame(12, (int) $detailRows[1][5]);
        $this->assertSame('10/11/2026 10:00', $detailRows[1][8]);
        $this->assertSame('Selesai', $detailRows[1][9]);
        $this->assertNotContains('Makanan Donor B', array_column($detailRows, 3));
    }

    public function test_donor_export_includes_more_than_eight_completed_claims(): void
    {
        [$donorUser, $donorProfile] = $this->createDonor('Donor Riwayat Lengkap');
        [, $recipient] = $this->createRecipient('Panti Riwayat Lengkap');
        $category = FoodCategory::create(['nama_kategori' => 'Makanan Siap Saji']);

        $expectedTitles = [];

        for ($index = 1; $index <= 10; $index++) {
            $title = sprintf('Riwayat Klaim %02d', $index);
            $expectedTitles[] = $title;

            $post = $this->createFoodPost($donorProfile, $category, $title, 1);

            $this->createClaim($post, $recipient, 1, [
                'completed_at' => Carbon::parse('2026-11-01 10:00:00')->addDays($index),
                'tanggal_klaim' => Carbon::parse('2026-11-01')->addDays($index),
            ]);
        }

        $response = $this->actingAs($donorUser)->get(route('donor.export'));

        $response->assertOk()
            ->assertDownload('laporan-dampak-donor.xlsx');

        Storage::fake('local');
        Storage::disk('local')->put('donor-history-export.xlsx', $response->streamedContent());

        $spreadsheet = IOFactory::load(Storage::disk('local')->path('donor-history-export.xlsx'));
        $detailRows = $spreadsheet->getSheet(1)->toArray();
        $titles = array_column(array_slice($detailRows, 1), 3);

        sort($expectedTitles);
        sort($titles);

        $this->assertCount(11, $detailRows);
        $this->assertSame($expectedTitles, $titles);
    }

    public function test_donor_export_rejects_invalid_period_without_downloading(): void
    {
        [$donorUser] = $this->createDonor('Resto Validasi Filter');

        Excel::spy();

        $response = $this->actingAs($donorUser)->get(route('donor.export', [
            'start_datetime' => '2026-11-22T15:00',
            'end_datetime' => '2026-11-20T09:00',
        ]));

        $response->assertRedirect(route('dashboard.donor'))
            ->assertSessionHasErrors('end_datetime');

        Excel::shouldNotHaveReceived('download');
    }

    public function test_donor_export_without_data_redirects_with_notice_and_preserves_filter(): void
    {
        [$donorUser] = $this->createDonor('Resto Baru Kosong');
        $filters = ['start_datetime' => '2026-11-01T00:00'];

        Excel::spy();

        $response = $this->actingAs($donorUser)->get(route('donor.export', $filters));

        $response->assertRedirect(route('dashboard.donor', $filters))
            ->assertSessionHas('error', 'Tidak ada data penyaluran untuk diekspor.');

        Excel::shouldNotHaveReceived('download');
    }

    public function test_donor_empty_export_renders_notice_on_dashboard(): void
    {
        [$donorUser] = $this->createDonor('Resto Notifikasi Kosong');
        $filters = ['start_datetime' => '2026-11-01T00:00'];

        Excel::spy();

        $response = $this->actingAs($donorUser)->get(route('donor.export', $filters));

        $response->assertRedirect(route('dashboard.donor', $filters));

        $this->followRedirects($response)
            ->assertOk()
            ->assertSee('Tidak ada data penyaluran untuk diekspor.');

        Excel::shouldNotHaveReceived('download');
    }

    public function test_donor_without_profile_cannot_export_platform_data(): void
    {
        $donorUser = $this->createActiveUser(Role::Donor, 'Donor Tanpa Profil');

        Excel::spy();

        $response = $this->actingAs($donorUser)->get(route('donor.export'));

        $response->assertRedirect(route('dashboard.donor'))
            ->assertSessionHas('error', 'Tidak ada data penyaluran untuk diekspor.');

        Excel::shouldNotHaveReceived('download');
    }

    public function test_non_donor_cannot_export_donor_report(): void
    {
        [$recipientUser] = $this->createRecipient('Panti Uji Akses');
        $adminUser = $this->createActiveUser(Role::Administrator, 'Admin Uji Akses');

        Excel::spy();

        $this->actingAs($recipientUser)
            ->get(route('donor.export'))
            ->assertForbidden();

        $this->actingAs($adminUser)
            ->get(route('donor.export'))
            ->assertForbidden();

        Excel::shouldNotHaveReceived('download');
    }

    public function test_guest_cannot_export_donor_report(): void
    {
        Excel::spy();

        $this->get(route('donor.export'))
            ->assertRedirect(route('login'));

        Excel::shouldNotHaveReceived('download');
    }

    private function createActiveUser(Role $role, ?string $name = null): User
    {
        return User::factory()->create([
            'nama' => $name ?? fake()->name(),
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
        $user = $this->createActiveUser(Role::Donor, $namaUsaha);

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
        $user = $this->createActiveUser(Role::Penerima, $namaLembaga);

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
            'deskripsi' => 'Makanan siap konsumsi untuk pengujian ekspor dampak donor.',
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

    /**
     * @param  array{completed_at?: Carbon|null, status?: string, metode_pengambilan?: string, tanggal_klaim?: Carbon}  $attributes
     */
    private function createClaim(
        FoodPost $post,
        RecipientProfile $recipient,
        int $porsi,
        array $attributes = [],
    ): Claim {
        $completedAt = array_key_exists('completed_at', $attributes)
            ? $attributes['completed_at']
            : Carbon::parse('2026-11-10 10:00:00');

        return Claim::create([
            'post_id' => $post->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => $porsi,
            'status' => $attributes['status'] ?? 'completed',
            'metode_pengambilan' => $attributes['metode_pengambilan'] ?? Claim::METHOD_AMBIL_SENDIRI,
            'kode_verifikasi' => '123456',
            'tanggal_klaim' => $attributes['tanggal_klaim'] ?? ($completedAt?->copy()->startOfDay() ?? Carbon::parse('2026-11-10')),
            'approved_at' => $completedAt?->copy()->subHour(),
            'completed_at' => $completedAt,
        ]);
    }
}
