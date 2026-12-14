<?php

namespace Tests\Browser;

use App\Enums\FoodPostStatus;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\CourierDetail;
use App\Models\DonorProfile;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use App\Models\RecipientProfile;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class AdminClaimManagementTest extends DuskTestCase
{
    /**
     * Administrator dapat menolak klaim dari halaman detail tanpa mengubah stok.
     */
    public function test_tc_22_01_admin_can_reject_a_claim_from_the_detail_page(): void
    {
        $admin = $this->createAdmin();
        $tag = Str::random(6);
        $donor = $this->createDonor($tag);
        $recipient = $this->createRecipient($tag);
        $post = $this->createFoodPost($donor, 'Makanan Tolak '.$tag, [
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
        ]);
        $claim = $this->createClaim($post, $recipient, [
            'status' => 'pending',
            'jumlah_porsi' => 2,
        ]);

        $this->browse(function (Browser $browser) use ($admin, $claim) {
            $browser->loginAs($admin)
                ->visit('/admin/claims/'.$claim->id)
                ->assertSee('Detail Klaim #'.$claim->id)
                ->click('@edit-claim')
                ->waitForLocation('/admin/claims/'.$claim->id.'/edit')
                ->assertSee('Ubah Klaim')
                ->select('status', 'rejected')
                ->press('Simpan Perubahan')
                ->waitForLocation('/admin/claims')
                ->assertSee('Klaim berhasil diperbarui');
        });

        $this->assertSame('rejected', $claim->fresh()->status);
        $this->assertSame(10, (int) $post->fresh()->sisa_porsi);
    }

    /**
     * Administrator dapat menghapus klaim disetujui dan porsi dikembalikan.
     */
    public function test_tc_22_02_admin_can_delete_an_approved_claim_and_restore_stock(): void
    {
        $admin = $this->createAdmin();
        $tag = Str::random(6);
        $donor = $this->createDonor($tag);
        $recipient = $this->createRecipient($tag);
        $post = $this->createFoodPost($donor, 'Makanan Hapus '.$tag, [
            'jumlah_porsi' => 10,
            'sisa_porsi' => 7,
        ]);
        $claim = $this->createClaim($post, $recipient, [
            'status' => 'approved',
            'jumlah_porsi' => 3,
            'approved_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($admin, $claim, $tag) {
            $browser->loginAs($admin)
                ->visit('/admin/claims?q='.urlencode($tag))
                ->waitFor('@delete-claim-'.$claim->id)
                ->assertSee($tag)
                ->click('@delete-claim-'.$claim->id)
                ->acceptDialog()
                ->waitForLocation('/admin/claims')
                ->assertSee('Klaim berhasil dihapus');
        });

        $this->assertDatabaseMissing('claims', ['id' => $claim->id]);
        $this->assertSame(10, (int) $post->fresh()->sisa_porsi);
    }

    /**
     * Klaim selesai tidak menawarkan aksi hapus dan tetap tersimpan.
     */
    public function test_tc_22_03_completed_claim_has_no_delete_action(): void
    {
        $admin = $this->createAdmin();
        $tag = Str::random(6);
        $donor = $this->createDonor($tag);
        $recipient = $this->createRecipient($tag);
        $post = $this->createFoodPost($donor, 'Makanan Selesai '.$tag);
        $claim = $this->createClaim($post, $recipient, [
            'status' => 'completed',
            'jumlah_porsi' => 1,
            'approved_at' => now()->subHour(),
            'completed_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($admin, $claim) {
            $browser->loginAs($admin)
                ->visit('/admin/claims/'.$claim->id)
                ->assertSee('Detail Klaim #'.$claim->id)
                ->assertSee('Selesai')
                ->assertDontSee('Ubah Klaim')
                ->assertDontSee('Hapus Klaim')
                ->assertMissing('@edit-claim')
                ->assertMissing('@delete-claim-detail');
        });

        $this->assertDatabaseHas('claims', [
            'id' => $claim->id,
            'status' => 'completed',
        ]);
    }

    /**
     * Pencarian tag, filter status ditolak, dan tombol reset bekerja bersama.
     */
    public function test_tc_22_04_admin_can_search_filter_by_status_and_reset(): void
    {
        $admin = $this->createAdmin();
        $tag = Str::random(6);
        $donor = $this->createDonor($tag);
        $recipient = $this->createRecipient($tag);
        $rejectedPost = $this->createFoodPost($donor, 'Makanan Ditolak '.$tag);
        $pendingPost = $this->createFoodPost($donor, 'Makanan Menunggu '.$tag);
        $rejectedClaim = $this->createClaim($rejectedPost, $recipient, ['status' => 'rejected']);
        $pendingClaim = $this->createClaim($pendingPost, $recipient, ['status' => 'pending']);

        $this->browse(function (Browser $browser) use ($admin, $tag, $rejectedPost, $pendingPost) {
            $browser->loginAs($admin)
                ->visit('/admin/claims')
                ->type('q', $tag)
                ->press('Filter')
                ->waitForText($rejectedPost->judul)
                ->assertSee($rejectedPost->judul)
                ->assertSee($pendingPost->judul)
                ->assertQueryStringHas('q', $tag)
                ->select('status', 'ditolak')
                ->press('Filter')
                ->waitForText($rejectedPost->judul)
                ->assertSee($rejectedPost->judul)
                ->assertDontSee($pendingPost->judul)
                ->assertQueryStringHas('q', $tag)
                ->assertQueryStringHas('status', 'ditolak')
                ->clickLink('Reset')
                ->waitForText($pendingPost->judul)
                ->assertSee($rejectedPost->judul)
                ->assertSee($pendingPost->judul)
                ->assertQueryStringMissing('q')
                ->assertQueryStringMissing('status');
        });

        $this->assertDatabaseHas('claims', ['id' => $rejectedClaim->id, 'status' => 'rejected']);
        $this->assertDatabaseHas('claims', ['id' => $pendingClaim->id, 'status' => 'pending']);
    }

    /**
     * Detail klaim menampilkan data kurir tanpa membocorkan kode verifikasi.
     */
    public function test_tc_22_05_detail_shows_courier_data_without_verification_code(): void
    {
        $admin = $this->createAdmin();
        $tag = Str::random(6);
        $donor = $this->createDonor($tag);
        $recipient = $this->createRecipient($tag);
        $post = $this->createFoodPost($donor, 'Makanan Kurir '.$tag);
        $driverName = 'Kurir '.$tag;
        $courierCode = 'GJK-'.$tag;
        $claim = $this->createClaim($post, $recipient, [
            'status' => 'completed',
            'metode_pengambilan' => Claim::METHOD_KURIR_ONLINE,
            'kode_verifikasi' => '482915',
            'approved_at' => now()->subHours(2),
            'completed_at' => now()->subHour(),
        ]);

        CourierDetail::create([
            'claim_id' => $claim->id,
            'platform' => CourierDetail::PLATFORM_GOJEK,
            'nama_pengemudi' => $driverName,
            'no_kendaraan' => 'D 4321 XY',
            'kode_verifikasi_kurir' => $courierCode,
            'foto_bukti' => 'seed/placeholder.webp',
        ]);

        $this->browse(function (Browser $browser) use ($admin, $claim, $driverName, $courierCode) {
            $browser->loginAs($admin)
                ->visit('/admin/claims/'.$claim->id)
                ->assertSee('Detail Klaim #'.$claim->id)
                ->assertSee('Kurir Online')
                ->assertSee(CourierDetail::PLATFORM_GOJEK)
                ->assertSee($driverName)
                ->assertSee('D 4321 XY')
                ->assertSee($courierCode)
                ->assertSee('Sudah dibuat')
                ->assertDontSee('482915');
        });

        $this->assertDatabaseHas('claims', [
            'id' => $claim->id,
            'kode_verifikasi' => '482915',
        ]);
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'nama' => 'Admin Klaim '.Str::random(6),
            'email' => 'admin-klaim-'.Str::random(10).'@foodbridge.test',
            'role' => Role::Administrator,
            'status_akun' => 'aktif',
        ]);
    }

    private function createDonor(string $tag): DonorProfile
    {
        $user = User::factory()->create([
            'nama' => 'Donor '.$tag,
            'email' => 'donor-'.$tag.'-'.Str::random(6).'@foodbridge.test',
            'role' => Role::Donor,
            'status_akun' => 'aktif',
        ]);

        return $user->donorProfile()->create([
            'nama_usaha' => 'Dapur Uji '.$tag,
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor Dusk No. 1, Jakarta',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);
    }

    private function createRecipient(string $tag): RecipientProfile
    {
        $user = User::factory()->create([
            'nama' => 'Penerima '.$tag,
            'email' => 'penerima-'.$tag.'-'.Str::random(6).'@foodbridge.test',
            'role' => Role::Penerima,
            'status_akun' => 'aktif',
        ]);

        return $user->recipientProfile()->create([
            'nama_lembaga' => 'Panti Uji '.$tag,
            'jenis_lembaga' => 'Panti asuhan',
            'alamat' => 'Jl. Penerima Dusk No. 2, Jakarta',
            'lat' => -6.3,
            'lng' => 106.9,
        ]);
    }

    private function createFoodPost(DonorProfile $donor, string $title, array $overrides = []): FoodPost
    {
        $category = FoodCategory::firstOrCreate(['nama_kategori' => 'Karbohidrat']);

        return FoodPost::create($overrides + [
            'judul' => $title,
            'deskripsi' => 'Makanan untuk pengujian manajemen klaim admin.',
            'foto' => 'seed/placeholder.webp',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Makanan Dusk No. 3, Jakarta',
            'lat' => -6.2,
            'lng' => 106.8,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donor->id,
            'category_id' => $category->id,
        ]);
    }

    private function createClaim(FoodPost $post, RecipientProfile $recipient, array $overrides = []): Claim
    {
        return Claim::create($overrides + [
            'post_id' => $post->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => 1,
            'status' => 'pending',
            'tanggal_klaim' => now()->toDateString(),
            'approved_at' => null,
            'completed_at' => null,
        ]);
    }
}
