<?php

namespace Tests\Feature\Admin;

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
class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_view_platform_impact_dashboard(): void
    {
        $admin = $this->createActiveUser(Role::Administrator, 'Admin Utama');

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

        // Pending claim should not be counted in distributed portions
        Claim::create([
            'post_id' => $postOne->id,
            'recipient_id' => $recipientTwo->id,
            'jumlah_porsi' => 10,
            'status' => 'pending',
            'tanggal_klaim' => Carbon::parse('2026-11-23'),
        ]);

        $response = $this->actingAs($admin)->get(route('dashboard.admin'));

        $response->assertOk()
            ->assertViewHas('totalPortionsDistributed', 75)
            ->assertViewHas('completedClaimsCount', 2)
            ->assertViewHas('activeDonorsCount', 2)
            ->assertViewHas('activeRecipientsCount', 2)
            ->assertViewHas('estimatedBeneficiaries', 75)
            ->assertSee('Dashboard Dampak & Operasional FoodBridge')
            ->assertSee('Nasi Box Ayam Bakar')
            ->assertSee('Roti Manis Gandum')
            ->assertSee('Resto Berkah Nusantara')
            ->assertSee('Panti Asuhan Kasih')
            ->assertSee('Nasi & Lauk')
            ->assertSee('Roti & Kue');
    }

    public function test_administrator_can_filter_platform_dashboard_by_date_and_time_range(): void
    {
        $admin = $this->createActiveUser(Role::Administrator);
        [, $donor] = $this->createDonor('Dapur Donasi Satu');
        [, $recipient] = $this->createRecipient('Panti Harapan Bangsa');
        $category = FoodCategory::create(['nama_kategori' => 'Makanan Siap Saji']);

        $postEarly = $this->createFoodPost($donor, $category, 'Paket Makan Siang Awal', 50);
        $postLate = $this->createFoodPost($donor, $category, 'Paket Makan Malam Akhir', 60);

        Claim::create([
            'post_id' => $postEarly->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => 30,
            'status' => 'completed',
            'metode_pengambilan' => 'ambil_sendiri',
            'tanggal_klaim' => Carbon::parse('2026-11-12'),
            'approved_at' => Carbon::parse('2026-11-12 08:00:00'),
            'completed_at' => Carbon::parse('2026-11-12 09:30:00'),
        ]);

        Claim::create([
            'post_id' => $postLate->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => 45,
            'status' => 'completed',
            'metode_pengambilan' => 'ambil_sendiri',
            'tanggal_klaim' => Carbon::parse('2026-11-22'),
            'approved_at' => Carbon::parse('2026-11-22 15:00:00'),
            'completed_at' => Carbon::parse('2026-11-22 16:00:00'),
        ]);

        $response = $this->actingAs($admin)->get(route('dashboard.admin', [
            'start_datetime' => '2026-11-20T00:00',
            'end_datetime' => '2026-11-23T23:59',
        ]));

        $response->assertOk()
            ->assertViewHas('totalPortionsDistributed', 45)
            ->assertViewHas('completedClaimsCount', 1)
            ->assertSee('Paket Makan Malam Akhir')
            ->assertDontSee('Paket Makan Siang Awal');
    }

    public function test_administrator_dashboard_rejects_invalid_date_and_time_range_filter(): void
    {
        $admin = $this->createActiveUser(Role::Administrator);

        $response = $this->actingAs($admin)->get(route('dashboard.admin', [
            'start_datetime' => '2026-11-24T18:00',
            'end_datetime' => '2026-11-20T08:00',
        ]));

        $response->assertRedirect(route('dashboard.admin'))
            ->assertSessionHasErrors('end_datetime');
    }

    public function test_administrator_dashboard_displays_empty_state_when_no_completed_claims_exist(): void
    {
        $admin = $this->createActiveUser(Role::Administrator);

        $response = $this->actingAs($admin)->get(route('dashboard.admin'));

        $response->assertOk()
            ->assertViewHas('totalPortionsDistributed', 0)
            ->assertViewHas('completedClaimsCount', 0)
            ->assertSee('Belum ada data penyaluran makanan')
            ->assertSee('Belum ada riwayat penyaluran selesai yang tercatat pada periode ini.');
    }

    public function test_non_administrator_cannot_access_admin_dashboard(): void
    {
        [$donorUser] = $this->createDonor('Resto Uji Akses');
        [$recipientUser] = $this->createRecipient('Panti Uji Akses');

        $this->actingAs($donorUser)
            ->get(route('dashboard.admin'))
            ->assertForbidden();

        $this->actingAs($recipientUser)
            ->get(route('dashboard.admin'))
            ->assertForbidden();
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
