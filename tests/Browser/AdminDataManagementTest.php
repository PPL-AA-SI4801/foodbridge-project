<?php

namespace Tests\Browser;

use App\Enums\FoodPostStatus;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\DonorProfile;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use App\Models\RecipientProfile;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class AdminDataManagementTest extends DuskTestCase
{
    /**
     * Administrator dapat membuat akun donor lengkap dengan profil usahanya.
     */
    public function test_administrator_can_create_a_user(): void
    {
        $admin = $this->createAdmin();
        $suffix = strtolower(Str::random(10));
        $name = 'Donor Baru '.$suffix;
        $email = 'donor-baru-'.$suffix.'@example.test';
        $businessName = 'Dapur Baru '.$suffix;

        $this->browse(function (Browser $browser) use ($admin, $name, $email, $businessName) {
            $browser->loginAs($admin)
                ->visit('/admin/users')
                ->assertSee('Manajemen Pengguna')
                ->click('a[href$="/admin/users/create"]')
                ->waitForLocation('/admin/users/create')
                ->type('nama', $name)
                ->type('email', $email)
                ->type('no_hp', '081234567890')
                ->select('role', 'donor')
                ->waitFor('#donor_alamat:not([disabled])')
                ->type('password', 'rahasia123')
                ->type('password_confirmation', 'rahasia123')
                ->type('nama_usaha', $businessName)
                ->type('jenis_usaha', 'Restoran')
                ->type('#donor_alamat', 'Jl. Baru Dusk No. 1')
                ->clear('#donor_lat')
                ->type('#donor_lat', '-6.2')
                ->clear('#donor_lng')
                ->type('#donor_lng', '106.8')
                ->press('Simpan Akun')
                ->waitForLocation('/admin/users')
                ->assertSee('berhasil dibuat')
                ->assertSee($name)
                ->visit('/admin/users?q='.urlencode($email))
                ->waitForText($name)
                ->assertSee($email);
        });

        $this->assertDatabaseHas('users', [
            'email' => $email,
            'role' => Role::Donor->value,
        ]);
        $this->assertDatabaseHas('donor_profiles', ['nama_usaha' => $businessName]);
    }

    /**
     * Administrator dapat membuat klaim untuk penerima lalu menyetujuinya.
     */
    public function test_administrator_can_create_and_approve_a_claim(): void
    {
        $admin = $this->createAdmin();
        [, $donorProfile] = $this->createDonor();
        $recipient = $this->createRecipient();
        $category = FoodCategory::create(['nama_kategori' => 'Karbohidrat '.strtolower(Str::random(10))]);
        $post = $this->createFoodPost($donorProfile, $category, 'Nasi Kotak Dusk '.strtolower(Str::random(10)));

        $this->browse(function (Browser $browser) use ($admin, $recipient, $post) {
            $browser->loginAs($admin)
                ->visit('/admin/claims')
                ->assertSee('Manajemen Klaim')
                ->click('a[href$="/admin/claims/create"]')
                ->waitForLocation('/admin/claims/create')
                ->select('recipient_id', (string) $recipient->id)
                ->select('post_id', (string) $post->id)
                ->clear('jumlah_porsi')
                ->type('jumlah_porsi', '3')
                ->press('Simpan Klaim')
                ->waitForLocation('/admin/claims')
                ->assertSee('Klaim berhasil dibuat')
                ->assertSee($post->judul);
        });

        $claim = Claim::query()
            ->where('post_id', $post->id)
            ->where('recipient_id', $recipient->id)
            ->sole();

        $this->assertSame('pending', $claim->status);

        $this->browse(function (Browser $browser) use ($admin, $claim) {
            $browser->loginAs($admin)
                ->visit("/admin/claims/{$claim->id}/edit")
                ->assertSee('Ubah Klaim')
                ->select('status', 'approved')
                ->press('Simpan Perubahan')
                ->waitForLocation('/admin/claims')
                ->assertSee('Klaim berhasil diperbarui')
                ->assertSee('Disetujui');
        });

        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertSame(7, (int) $post->fresh()->sisa_porsi);
    }

    /**
     * TC-18-02: Administrator mengubah nama, nomor HP, dan profil usaha akun donor.
     */
    public function test_tc_18_02_administrator_can_update_a_user(): void
    {
        $admin = $this->createAdmin();
        [$donor, $profile] = $this->createDonor();
        $suffix = strtolower(Str::random(10));
        $newName = 'Donor Diubah '.$suffix;
        $newBusinessName = 'Dapur Diubah '.$suffix;

        $this->browse(function (Browser $browser) use ($admin, $donor, $newName, $newBusinessName) {
            $browser->loginAs($admin)
                ->visit('/admin/users?q='.urlencode($donor->email))
                ->waitForText($donor->nama)
                ->click('a[href$="/admin/users/'.$donor->id.'/edit"]')
                ->waitForLocation("/admin/users/{$donor->id}/edit")
                ->assertSee('Ubah Akun Pengguna')
                ->assertInputValue('email', $donor->email)
                ->clear('nama')
                ->type('nama', $newName)
                ->clear('no_hp')
                ->type('no_hp', '089876543210')
                ->clear('nama_usaha')
                ->type('nama_usaha', $newBusinessName)
                ->press('Simpan Perubahan')
                ->waitForLocation('/admin/users')
                ->assertSee('Akun '.$newName.' berhasil diperbarui.');
        });

        $donor->refresh();
        $this->assertSame($newName, $donor->nama);
        $this->assertSame('089876543210', $donor->no_hp);
        $this->assertSame(Role::Donor, $donor->role);
        $this->assertSame($newBusinessName, $profile->fresh()->nama_usaha);
    }

    /**
     * TC-18-03: Administrator menghapus akun donor yang belum punya postingan.
     */
    public function test_tc_18_03_administrator_can_delete_a_user(): void
    {
        $admin = $this->createAdmin();
        [$donor, $profile] = $this->createDonor();

        $this->browse(function (Browser $browser) use ($admin, $donor) {
            $browser->loginAs($admin)
                ->visit('/admin/users?q='.urlencode($donor->email))
                ->waitForText($donor->nama)
                ->click('@delete-user-'.$donor->id)
                ->waitForDialog()
                ->acceptDialog()
                ->waitForText('Akun berhasil dihapus.')
                ->assertPathIs('/admin/users')
                ->assertDontSee($donor->email);
        });

        $this->assertDatabaseMissing('users', ['id' => $donor->id]);
        $this->assertDatabaseMissing('donor_profiles', ['id' => $profile->id]);
    }

    /**
     * TC-18-04: Akun donor yang masih punya postingan makanan tidak bisa dihapus.
     */
    public function test_tc_18_04_donor_with_food_posts_cannot_be_deleted(): void
    {
        $admin = $this->createAdmin();
        [$donor, $profile] = $this->createDonor();
        $category = FoodCategory::create(['nama_kategori' => 'Lauk '.strtolower(Str::random(10))]);
        $this->createFoodPost($profile, $category, 'Postingan Donor '.strtolower(Str::random(10)));

        $this->browse(function (Browser $browser) use ($admin, $donor) {
            $browser->loginAs($admin)
                ->visit('/admin/users?q='.urlencode($donor->email))
                ->waitForText($donor->nama)
                ->click('@delete-user-'.$donor->id)
                ->waitForDialog()
                ->acceptDialog()
                ->waitForText('Akun donor tidak dapat dihapus karena masih memiliki postingan makanan.')
                ->visit('/admin/users?q='.urlencode($donor->email))
                ->waitForText($donor->nama)
                ->assertSee($donor->email);
        });

        $this->assertDatabaseHas('users', ['id' => $donor->id]);
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => Role::Administrator,
            'status_akun' => 'aktif',
        ]);
    }

    /**
     * @return array{0: User, 1: DonorProfile}
     */
    private function createDonor(): array
    {
        $suffix = strtolower(Str::random(10));
        $user = User::factory()->create([
            'role' => Role::Donor,
            'status_akun' => 'aktif',
        ]);

        $profile = $user->donorProfile()->create([
            'nama_usaha' => 'Dapur Dusk '.$suffix,
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor Dusk No. 1, Jakarta',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);

        return [$user, $profile];
    }

    private function createRecipient(): RecipientProfile
    {
        $suffix = strtolower(Str::random(10));
        $user = User::factory()->create([
            'role' => Role::Penerima,
            'status_akun' => 'aktif',
        ]);

        return $user->recipientProfile()->create([
            'nama_lembaga' => 'Panti Dusk '.$suffix,
            'jenis_lembaga' => 'Panti asuhan',
            'alamat' => 'Jl. Penerima Dusk No. 2, Jakarta',
            'lat' => -6.3,
            'lng' => 106.9,
        ]);
    }

    private function createFoodPost(DonorProfile $donor, FoodCategory $category, string $title): FoodPost
    {
        return FoodPost::create([
            'judul' => $title,
            'deskripsi' => 'Nasi kotak untuk pengujian admin.',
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
}
