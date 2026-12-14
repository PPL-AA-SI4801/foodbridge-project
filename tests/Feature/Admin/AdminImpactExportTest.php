<?php

namespace Tests\Feature\Admin;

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
use App\Services\ImpactReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class AdminImpactExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_export_includes_all_platform_claims_and_active_accounts(): void
    {
        $admin = $this->createActiveUser(Role::Administrator, 'Admin Utama');

        [$donorOneUser, $donorOne] = $this->createDonor('Resto Berkah Nusantara');
        [, $donorTwo] = $this->createDonor('Katering Harapan Jaya');
        [$inactiveDonorUser] = $this->createDonor('Resto Nonaktif');

        $inactiveDonorUser->update(['status_akun' => AccountStatus::Diblokir]);

        [, $recipientOne] = $this->createRecipient('Panti Asuhan Kasih');
        [, $recipientTwo] = $this->createRecipient('Yayasan Peduli Sesama');

        $categoryNasi = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk']);
        $categoryRoti = FoodCategory::create(['nama_kategori' => 'Roti & Kue']);

        $postOne = $this->createFoodPost($donorOne, $categoryNasi, 'Nasi Box Ayam Bakar', 40);
        $postTwo = $this->createFoodPost($donorTwo, $categoryRoti, 'Roti Manis Gandum', 50);

        $claimOne = $this->createClaim($postOne, $recipientOne, 30, [
            'completed_at' => Carbon::parse('2026-11-12 09:30:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-12'),
        ]);

        $claimTwo = $this->createClaim($postTwo, $recipientTwo, 45, [
            'completed_at' => Carbon::parse('2026-11-22 16:00:00'),
            'metode_pengambilan' => Claim::METHOD_KURIR_ONLINE,
            'tanggal_klaim' => Carbon::parse('2026-11-22'),
        ]);

        $this->createClaim($postOne, $recipientTwo, 10, [
            'status' => 'pending',
            'completed_at' => null,
            'tanggal_klaim' => Carbon::parse('2026-11-23'),
        ]);

        $dashboard = $this->actingAs($admin)->get(route('dashboard.admin'));
        $dashboard->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('export-excel-button');

        Excel::fake();

        $this->actingAs($admin)
            ->get(route('admin.export'))
            ->assertOk();

        Excel::assertDownloaded('laporan-dampak-platform.xlsx', function (ImpactReportExport $export) use ($dashboard, $claimOne, $claimTwo): bool {
            $summary = $export->summary();
            $sheet = $export->detailSheet();
            $claims = $sheet->query()->get();
            $rows = $claims->map(fn (Claim $claim): array => $sheet->map($claim));

            return $summary['total_portions_distributed'] === 75
                && $summary['completed_claims_count'] === 2
                && $summary['helped_recipients_count'] === 2
                && $summary['estimated_beneficiaries'] === 75
                && $summary['active_donors_count'] === 2
                && $summary['active_recipients_count'] === 2
                && $summary['total_portions_distributed'] === $dashboard->viewData('totalPortionsDistributed')
                && $summary['completed_claims_count'] === $dashboard->viewData('completedClaimsCount')
                && $summary['helped_recipients_count'] === $dashboard->viewData('helpedRecipientsCount')
                && $summary['active_donors_count'] === $dashboard->viewData('activeDonorsCount')
                && $summary['active_recipients_count'] === $dashboard->viewData('activeRecipientsCount')
                && $claims->pluck('id')->all() === [$claimTwo->id, $claimOne->id]
                && in_array('Donatur Penyalur', $sheet->headings(), true)
                && $rows->contains(fn (array $row): bool => $row[1] === 'Resto Berkah Nusantara')
                && $rows->contains(fn (array $row): bool => $row[1] === 'Katering Harapan Jaya')
                && $rows->contains(fn (array $row): bool => $row[2] === 'Panti Asuhan Kasih')
                && $rows->contains(fn (array $row): bool => $row[6] === 30)
                && in_array('ID Klaim', $sheet->headings(), true)
                && in_array('Tanggal Persetujuan', $sheet->headings(), true)
                && in_array('Tanggal Penyelesaian', $sheet->headings(), true)
                && in_array('Status Penyaluran', $sheet->headings(), true)
                && $rows->contains(fn (array $row): bool => $row[0] === $claimOne->id)
                && $rows->contains(fn (array $row): bool => $row[0] === $claimTwo->id)
                && $rows->every(fn (array $row): bool => $row[10] === 'Selesai')
                && $export->categoryBreakdown() === [
                    ['category' => 'Roti & Kue', 'portions' => 45, 'claims' => 1, 'percentage' => 60],
                    ['category' => 'Nasi & Lauk', 'portions' => 30, 'claims' => 1, 'percentage' => 40],
                ];
        });
    }

    public function test_administrator_export_endpoint_returns_real_workbook_with_multiple_donors(): void
    {
        $admin = $this->createActiveUser(Role::Administrator);
        [, $donorOne] = $this->createDonor('Donor Platform A');
        [, $donorTwo] = $this->createDonor('Donor Platform B');

        [, $recipient] = $this->createRecipient('Panti Platform Bersama');
        $category = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk']);

        $postOne = $this->createFoodPost($donorOne, $category, 'Makanan Platform A', 20);
        $postTwo = $this->createFoodPost($donorTwo, $category, 'Makanan Platform B', 30);

        $this->createClaim($postOne, $recipient, 8, [
            'completed_at' => Carbon::parse('2026-11-10 10:00:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-10'),
        ]);

        $this->createClaim($postTwo, $recipient, 12, [
            'completed_at' => Carbon::parse('2026-11-11 10:00:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-11'),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.export'));

        $response->assertOk()
            ->assertDownload('laporan-dampak-platform.xlsx');

        Storage::fake('local');
        Storage::disk('local')->put('admin-real-export.xlsx', $response->streamedContent());

        $spreadsheet = IOFactory::load(Storage::disk('local')->path('admin-real-export.xlsx'));
        $detailRows = $spreadsheet->getSheet(1)->toArray();
        $donorNames = array_column($detailRows, 1);

        $this->assertCount(3, $detailRows);
        $this->assertContains('Donor Platform A', $donorNames);
        $this->assertContains('Donor Platform B', $donorNames);
    }

    public function test_administrator_export_respects_period_filter_and_legacy_completed_at_fallback(): void
    {
        $admin = $this->createActiveUser(Role::Administrator);
        [, $donor] = $this->createDonor('Dapur Donasi Satu');
        [, $recipient] = $this->createRecipient('Panti Harapan Bangsa');
        $category = FoodCategory::create(['nama_kategori' => 'Makanan Siap Saji']);

        $postEarly = $this->createFoodPost($donor, $category, 'Paket Makan Siang Awal', 50);
        $postLate = $this->createFoodPost($donor, $category, 'Paket Makan Malam Akhir', 60);
        $postLegacy = $this->createFoodPost($donor, $category, 'Paket Data Lama', 40);

        $this->createClaim($postEarly, $recipient, 30, [
            'completed_at' => Carbon::parse('2026-11-12 09:30:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-12'),
        ]);

        $claimLate = $this->createClaim($postLate, $recipient, 45, [
            'completed_at' => Carbon::parse('2026-11-22 16:00:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-22'),
        ]);

        $claimLegacy = $this->createClaim($postLegacy, $recipient, 20, [
            'completed_at' => null,
            'tanggal_klaim' => Carbon::parse('2026-11-21'),
        ]);

        $filters = [
            'start_datetime' => '2026-11-20T00:00',
            'end_datetime' => '2026-11-23T23:59',
        ];

        $dashboard = $this->actingAs($admin)->get(route('dashboard.admin', $filters));
        $dashboard->assertOk()
            ->assertSee(route('admin.export', $filters));

        Excel::fake();

        $this->actingAs($admin)
            ->get(route('admin.export', $filters))
            ->assertOk();

        Excel::assertDownloaded('laporan-dampak-platform.xlsx', function (ImpactReportExport $export) use ($dashboard, $claimLate, $claimLegacy): bool {
            $summary = $export->summary();
            $claims = $export->detailSheet()->query()->get();

            return $summary['total_portions_distributed'] === 65
                && $summary['completed_claims_count'] === 2
                && $summary['active_donors_count'] === 1
                && $summary['active_recipients_count'] === 1
                && $summary['total_portions_distributed'] === $dashboard->viewData('totalPortionsDistributed')
                && $summary['completed_claims_count'] === $dashboard->viewData('completedClaimsCount')
                && $claims->pluck('id')->all() === [$claimLate->id, $claimLegacy->id]
                && str_contains($export->meta()['period'], '20/11/2026')
                && $export->categoryBreakdown() === [
                    ['category' => 'Makanan Siap Saji', 'portions' => 65, 'claims' => 2, 'percentage' => 100],
                ];
        });
    }

    public function test_administrator_export_workbook_contains_summary_and_detail_sheets(): void
    {
        [, $donor] = $this->createDonor('Resto Berkah Nusantara');
        [, $recipient] = $this->createRecipient('Panti Asuhan Kasih');
        $category = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk']);
        $post = $this->createFoodPost($donor, $category, 'Nasi Box Ayam Bakar', 40);

        $this->createClaim($post, $recipient, 25, [
            'completed_at' => Carbon::parse('2026-11-12 09:30:00'),
            'tanggal_klaim' => Carbon::parse('2026-11-12'),
        ]);

        $reports = app(ImpactReportService::class);
        $query = $reports->platformCompletedClaimsQuery();
        $summary = [
            ...$reports->summary($query),
            ...$reports->activeAccountCounts(),
        ];

        $export = new ImpactReportExport(
            $query,
            $summary,
            $reports->categoryBreakdown($query, $summary['total_portions_distributed']),
            [
                'scope' => 'Seluruh platform FoodBridge',
                'period' => 'Seluruh periode',
                'generated_at' => '06/12/2026 10:00',
            ],
            true,
        );

        Storage::fake('local');
        Excel::store($export, 'impact-report.xlsx', 'local');

        $spreadsheet = IOFactory::load(Storage::disk('local')->path('impact-report.xlsx'));

        $summaryRows = $spreadsheet->getSheet(0)->toArray();
        $totalPortionsRow = collect($summaryRows)->first(
            fn (array $row): bool => ($row[0] ?? null) === 'Total Porsi Tersalurkan'
        );
        $detailRows = $spreadsheet->getSheet(1)->toArray();

        $this->assertSame(['Ringkasan Dampak', 'Detail Penyaluran'], $spreadsheet->getSheetNames());
        $this->assertNotNull($totalPortionsRow);
        $this->assertSame(25, (int) $totalPortionsRow[1]);
        $this->assertSame('Donatur Penyalur', $detailRows[0][1]);
        $this->assertSame('Resto Berkah Nusantara', $detailRows[1][1]);
        $this->assertSame('Panti Asuhan Kasih', $detailRows[1][2]);
        $this->assertSame('Nasi & Lauk', $detailRows[1][5]);
        $this->assertSame(25, (int) $detailRows[1][6]);
        $this->assertSame('12/11/2026 09:30', $detailRows[1][9]);
        $this->assertSame('Selesai', $detailRows[1][10]);
    }

    public function test_administrator_export_rejects_invalid_period_without_downloading(): void
    {
        $admin = $this->createActiveUser(Role::Administrator);

        Excel::spy();

        $response = $this->actingAs($admin)->get(route('admin.export', [
            'start_datetime' => '2026-11-24T18:00',
            'end_datetime' => '2026-11-20T08:00',
        ]));

        $response->assertRedirect(route('dashboard.admin'))
            ->assertSessionHasErrors('end_datetime');

        Excel::shouldNotHaveReceived('download');
    }

    public function test_administrator_export_without_data_redirects_with_notice_and_preserves_filter(): void
    {
        $admin = $this->createActiveUser(Role::Administrator);
        $filters = ['end_datetime' => '2026-11-30T23:59'];

        Excel::spy();

        $response = $this->actingAs($admin)->get(route('admin.export', $filters));

        $response->assertRedirect(route('dashboard.admin', $filters))
            ->assertSessionHas('error', 'Tidak ada data penyaluran untuk diekspor.');

        Excel::shouldNotHaveReceived('download');
    }

    public function test_administrator_empty_export_renders_notice_on_dashboard(): void
    {
        $admin = $this->createActiveUser(Role::Administrator);
        $filters = ['end_datetime' => '2026-11-30T23:59'];

        Excel::spy();

        $response = $this->actingAs($admin)->get(route('admin.export', $filters));

        $response->assertRedirect(route('dashboard.admin', $filters));

        $this->followRedirects($response)
            ->assertOk()
            ->assertSee('Tidak ada data penyaluran untuk diekspor.');

        Excel::shouldNotHaveReceived('download');
    }

    public function test_non_administrator_cannot_export_platform_report(): void
    {
        [$donorUser] = $this->createDonor('Resto Uji Akses');
        [$recipientUser] = $this->createRecipient('Panti Uji Akses');

        Excel::spy();

        $this->actingAs($donorUser)
            ->get(route('admin.export'))
            ->assertForbidden();

        $this->actingAs($recipientUser)
            ->get(route('admin.export'))
            ->assertForbidden();

        Excel::shouldNotHaveReceived('download');
    }

    public function test_guest_cannot_export_platform_report(): void
    {
        Excel::spy();

        $this->get(route('admin.export'))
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
            'deskripsi' => 'Makanan siap konsumsi untuk pengujian ekspor dampak admin.',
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
