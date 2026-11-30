<?php

namespace Tests\Feature;

use App\Enums\FoodPostStatus;
use App\Enums\FoodSource;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\DonorProfile;
use App\Models\FoodPost;
use App\Models\RecipientProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class CleanupDuskTestPostsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cleanup_only_disables_exact_dusk_artifacts(): void
    {
        $donor = $this->donorProfile();
        $recipient = $this->recipientProfile();

        $artifact = $this->foodPost($donor, ['judul' => 'Postingan Berklaim 6b05bbb66fd0d']);
        $lookAlike = $this->foodPost($donor, ['judul' => 'Postingan Berklaim Saya']);
        $withoutCode = $this->foodPost($donor, ['judul' => 'Postingan Berklaim abcdef1234567']);

        $this->claim($recipient, $artifact, 'ABC123');
        $this->claim($recipient, $lookAlike, 'XYZ789');

        $this->artisan('foodbridge:cleanup-dusk-test-posts --dry-run')->assertSuccessful();
        $this->assertSame(FoodPostStatus::Tersedia, $artifact->fresh()->status);

        $this->artisan('foodbridge:cleanup-dusk-test-posts --force')->assertSuccessful();

        $this->assertDatabaseHas('food_posts', ['id' => $artifact->id]);
        $this->assertSame(FoodPostStatus::Habis, $artifact->fresh()->status);
        $this->assertSame(0, $artifact->fresh()->sisa_porsi);
        $this->assertSame(FoodPostStatus::Tersedia, $lookAlike->fresh()->status);
        $this->assertSame(FoodPostStatus::Tersedia, $withoutCode->fresh()->status);
        $this->assertDatabaseCount('claims', 2);
    }

    private function donorProfile(): DonorProfile
    {
        $user = User::factory()->create([
            'role' => Role::Donor,
            'status_akun' => 'aktif',
        ]);

        return $user->donorProfile()->create([
            'nama_usaha' => 'Dapur Bersih',
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);
    }

    private function recipientProfile(): RecipientProfile
    {
        $user = User::factory()->create([
            'role' => Role::Penerima,
            'status_akun' => 'aktif',
        ]);

        return $user->recipientProfile()->create([
            'nama_lembaga' => 'Panti Harapan',
            'jenis_lembaga' => 'Panti Asuhan',
            'alamat' => 'Jl. Penerima',
            'lat' => -6.21,
            'lng' => 106.81,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function foodPost(DonorProfile $donor, array $overrides = []): FoodPost
    {
        return FoodPost::create(array_merge([
            'judul' => 'Nasi Box',
            'deskripsi' => 'Nasi box siap santap',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
            'alamat' => 'Jl. Merdeka 1',
            'lat' => -6.2,
            'lng' => 106.8,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donor->id,
        ], $overrides));
    }

    private function claim(RecipientProfile $recipient, FoodPost $post, string $code): void
    {
        Claim::create([
            'post_id' => $post->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => 1,
            'status' => 'pending',
            'kode_verifikasi' => $code,
            'tanggal_klaim' => today(),
        ]);
    }
}
