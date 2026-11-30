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
     * Administrator dapat membuat kategori gizi baru.
     */
    public function test_administrator_can_create_a_category(): void
    {
        $admin = $this->createAdmin();
        $categoryName = 'Makanan Berkuah '.strtolower(Str::random(10));

        $this->browse(function (Browser $browser) use ($admin, $categoryName) {
            $browser->loginAs($admin)
                ->visit('/admin/categories')
                ->assertSee('Kategori Gizi')
                ->click('a[href$="/admin/categories/create"]')
                ->waitForLocation('/admin/categories/create')
                ->type('nama_kategori', $categoryName)
                ->press('Simpan Kategori')
                ->waitForLocation('/admin/categories')
                ->assertSee('berhasil dibuat')
                ->assertSee($categoryName);
        });

        $this->assertDatabaseHas('food_categories', ['nama_kategori' => $categoryName]);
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
