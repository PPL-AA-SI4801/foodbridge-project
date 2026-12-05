<?php

namespace Tests\Feature\Donor;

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
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class DonorDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_donor_can_view_own_distribution_impact_dashboard_isolated_from_other_donors(): void
    {
        [$donorAUser, $donorAProfile] = $this->createDonor('Resto Berkah Donor A');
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

        // Completed claim belonging to Donor B must NOT be included in Donor A's dashboard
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

        $response = $this->actingAs($donorAUser)->get(route('dashboard.donor'));

        $response->assertOk()
            ->assertViewHas('totalPortionsDistributed', 40)
            ->assertViewHas('completedClaimsCount', 2)
            ->assertViewHas('helpedRecipientsCount', 2)
            ->assertViewHas('estimatedBeneficiaries', 40)
            ->assertSee('Resto Berkah Donor A')
            ->assertSee('Nasi Box Ayam Bakar Donor A')
            ->assertSee('Roti Gandum Donor A')
            ->assertDontSee('Sembako Donor B');
    }

    public function test_donor_can_filter_dashboard_impact_by_date_and_time_range(): void
    {
        [$donorUser, $donorProfile] = $this->createDonor('Resto Filter Waktu');
        [, $recipient] = $this->createRecipient('Panti Harapan Bangsa');
        $category = FoodCategory::create(['nama_kategori' => 'Makanan Siap Saji']);

        $postEarly = $this->createFoodPost($donorProfile, $category, 'Nasi Kotak Periode Awal', 40);
        $postLate = $this->createFoodPost($donorProfile, $category, 'Nasi Kotak Periode Akhir', 40);

        Claim::create([
            'post_id' => $postEarly->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => 25,
            'status' => 'completed',
            'metode_pengambilan' => 'ambil_sendiri',
            'tanggal_klaim' => Carbon::parse('2026-11-10'),
            'approved_at' => Carbon::parse('2026-11-10 09:00:00'),
            'completed_at' => Carbon::parse('2026-11-10 10:00:00'),
        ]);

        Claim::create([
            'post_id' => $postLate->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => 15,
            'status' => 'completed',
            'metode_pengambilan' => 'ambil_sendiri',
            'tanggal_klaim' => Carbon::parse('2026-11-20'),
            'approved_at' => Carbon::parse('2026-11-20 13:00:00'),
            'completed_at' => Carbon::parse('2026-11-20 14:00:00'),
        ]);

        $response = $this->actingAs($donorUser)->get(route('dashboard.donor', [
            'start_datetime' => '2026-11-18T00:00',
            'end_datetime' => '2026-11-21T23:59',
        ]));

        $response->assertOk()
            ->assertViewHas('totalPortionsDistributed', 15)
            ->assertViewHas('completedClaimsCount', 1)
            ->assertSee('Nasi Kotak Periode Akhir')
            ->assertDontSee('Nasi Kotak Periode Awal');
    }

    public function test_donor_dashboard_rejects_invalid_date_and_time_range_filter(): void
    {
        [$donorUser] = $this->createDonor('Resto Validasi Filter');

        $response = $this->actingAs($donorUser)->get(route('dashboard.donor', [
            'start_datetime' => '2026-11-22T15:00',
            'end_datetime' => '2026-11-20T09:00',
        ]));

        $response->assertRedirect(route('dashboard.donor'))
            ->assertSessionHasErrors('end_datetime');
    }

    public function test_donor_dashboard_displays_empty_state_when_no_completed_claims_exist(): void
    {
        [$donorUser] = $this->createDonor('Resto Baru Kosong');

        $response = $this->actingAs($donorUser)->get(route('dashboard.donor'));

        $response->assertOk()
            ->assertViewHas('totalPortionsDistributed', 0)
            ->assertViewHas('completedClaimsCount', 0)
            ->assertViewHas('helpedRecipientsCount', 0)
            ->assertSee('Belum ada data penyaluran makanan')
            ->assertSee('Belum ada data penyaluran pada periode tersebut.');
    }

    public function test_non_donor_or_inactive_donor_cannot_access_donor_dashboard(): void
    {
        [$recipientUser] = $this->createRecipient('Panti Uji Akses');
        $adminUser = $this->createActiveUser(Role::Administrator, 'Admin Uji Akses');

        $this->actingAs($recipientUser)
            ->get(route('dashboard.donor'))
            ->assertForbidden();

        $this->actingAs($adminUser)
            ->get(route('dashboard.donor'))
            ->assertForbidden();

        [$pendingDonor] = $this->createDonor('Resto Menunggu Verifikasi');
        $pendingDonor->update(['status_akun' => AccountStatus::Menunggu]);

        $this->actingAs($pendingDonor->refresh())
            ->get(route('dashboard.donor'))
            ->assertRedirect(route('login'));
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
