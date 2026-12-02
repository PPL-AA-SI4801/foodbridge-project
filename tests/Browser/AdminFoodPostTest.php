<?php

namespace Tests\Browser;

use App\Enums\FoodPostStatus;
use App\Enums\Role;
use App\Models\DonorProfile;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class AdminFoodPostTest extends DuskTestCase
{
    private static int $seq = 0;

    private function uniqueEmail(string $prefix): string
    {
        self::$seq++;

        return sprintf('%s-%d-%d-%s@example.com', strtolower($prefix), time(), self::$seq, strtolower(Str::random(4)));
    }

    /**
     * Administrator login melalui GUI, membuat postingan makanan baru untuk donatur, dan melihatnya di daftar.
     */
    public function test_administrator_can_view_and_create_food_post(): void
    {
        $admin = $this->createAdmin();
        [, $donorProfile] = $this->createDonor();
        $category = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk '.strtolower(Str::random(8))]);
        $title = 'Nasi Kotak Donasi Admin '.strtolower(Str::random(8));

        $sampleImage = $this->createTempJpeg();

        try {
            $this->browse(function (Browser $browser) use ($admin, $donorProfile, $category, $title, $sampleImage) {
                $browser->logout()
                    ->visit('/login')
                    ->type('@login-email', $admin->email)
                    ->type('@login-password', 'Password123!')
                    ->press('@login-submit')
                    ->waitForLocation('/dashboard/admin')
                    ->visit('/admin/food-posts')
                    ->assertSee('Manajemen Postingan Makanan')
                    ->click('a[href$="/admin/food-posts/create"]')
                    ->waitForLocation('/admin/food-posts/create')
                    ->select('donor_id', (string) $donorProfile->id)
                    ->type('judul', $title)
                    ->select('category_id', (string) $category->id)
                    ->type('deskripsi', 'Postingan dibuat oleh Administrator.')
                    ->clear('jumlah_porsi')
                    ->type('jumlah_porsi', '20')
                    ->clear('sisa_porsi')
                    ->type('sisa_porsi', '20')
                    ->attach('foto', $sampleImage)
                    ->type('alamat', 'Jl. Donatur Pusat No. 10')
                    ->press('Simpan Postingan')
                    ->waitForLocation('/admin/food-posts')
                    ->assertSee('Postingan makanan berhasil dibuat oleh Administrator')
                    ->assertSee($title)
                    ->logout();
            });
        } finally {
            @unlink($sampleImage);
        }

        $this->assertDatabaseHas('food_posts', ['judul' => $title]);
    }

    /**
     * Administrator login melalui GUI, lalu mengubah dan menghapus postingan miliknya sendiri.
     */
    public function test_administrator_can_edit_and_delete_food_post(): void
    {
        $admin = $this->createAdmin();
        [, $donorProfile] = $this->createDonor();
        $category = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk '.strtolower(Str::random(8))]);
        $title = 'Nasi Kotak Donasi Admin '.strtolower(Str::random(8));
        $updatedTitle = $title.' Diperbarui';

        $foodPost = FoodPost::create([
            'judul' => $title,
            'deskripsi' => 'Postingan yang akan diubah Administrator.',
            'foto' => 'seed/placeholder.webp',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Donatur Pusat No. 10',
            'lat' => -6.2,
            'lng' => 106.8,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'category_id' => $category->id,
        ]);

        $this->browse(function (Browser $browser) use ($admin, $foodPost, $title, $updatedTitle) {
            $browser->logout()
                ->visit('/login')
                ->type('@login-email', $admin->email)
                ->type('@login-password', 'Password123!')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/admin')
                ->visit('/admin/food-posts')
                ->assertSee($title)
                ->click('a[href$="/admin/food-posts/'.$foodPost->id.'/edit"]')
                ->waitForLocation("/admin/food-posts/{$foodPost->id}/edit")
                ->assertSee('Ubah Postingan Makanan')
                ->clear('judul')
                ->type('judul', $updatedTitle)
                ->clear('sisa_porsi')
                ->type('sisa_porsi', '5')
                ->press('Simpan Perubahan')
                ->waitForLocation('/admin/food-posts')
                ->waitForText($updatedTitle)
                ->assertSee('Postingan makanan berhasil diperbarui oleh Administrator')
                ->press('Hapus')
                ->acceptDialog()
                ->waitForText('Postingan makanan berhasil dihapus')
                ->assertDontSee($updatedTitle)
                ->logout();
        });

        $this->assertDatabaseMissing('food_posts', ['id' => $foodPost->id]);
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'email' => $this->uniqueEmail('admin'),
            'password' => Hash::make('Password123!'),
            'role' => Role::Administrator,
            'status_akun' => 'aktif',
        ]);
    }

    /**
     * @return array{0: User, 1: DonorProfile}
     */
    private function createDonor(): array
    {
        $user = User::factory()->create([
            'email' => $this->uniqueEmail('donor'),
            'password' => Hash::make('Password123!'),
            'role' => Role::Donor,
            'status_akun' => 'aktif',
        ]);

        $profile = $user->donorProfile()->create([
            'nama_usaha' => 'Dapur Donatur '.strtolower(Str::random(8)),
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor No. 1, Jakarta',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);

        return [$user, $profile];
    }

    /**
     * Generate a tiny valid 1x1 JPEG file without requiring the PHP GD extension.
     */
    private function createTempJpeg(): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dusk-food-'.uniqid().'.jpg';

        // Minimal valid 1x1 pixel JPEG binary (no GD extension needed)
        $minimalJpegBase64 = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';
        file_put_contents($path, base64_decode($minimalJpegBase64));

        return $path;
    }
}
