<?php

namespace Tests\Feature\Recipient;

use App\Enums\FoodPostStatus;
use App\Enums\FoodSource;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\DonorProfile;
use App\Models\FoodPost;
use App\Models\RecipientProfile;
use App\Models\User;
use Database\Seeders\FoodCategorySeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class FoodCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_recipient_can_view_the_food_catalog(): void
    {
        [$recipient] = $this->recipientProfile();
        $donor = $this->donorProfile();
        $foodPost = $this->foodPost($donor, ['judul' => 'Nasi Box Tersedia']);

        $response = $this->actingAs($recipient->user)->get(route('recipient.catalog.index'));

        $response
            ->assertOk()
            ->assertSee('Katalog Peta Pangan')
            ->assertSee('Peta pangan')
            ->assertSee($foodPost->judul);
    }

    public function test_catalog_only_lists_available_food_posts(): void
    {
        [$recipient] = $this->recipientProfile();
        $donor = $this->donorProfile();

        $available = $this->foodPost($donor, ['judul' => 'Ayam Tersedia']);
        $expired = $this->foodPost($donor, [
            'judul' => 'Ayam Lewat Waktu',
            'batas_konsumsi' => now()->subMinute(),
        ]);
        $soldOut = $this->foodPost($donor, [
            'judul' => 'Ayam Habis',
            'status' => FoodPostStatus::Habis,
        ]);
        $empty = $this->foodPost($donor, [
            'judul' => 'Ayam Tanpa Porsi',
            'sisa_porsi' => 0,
        ]);

        $response = $this->actingAs($recipient->user)->get(route('recipient.catalog.index'));

        $response->assertOk()->assertSee($available->judul);

        foreach ([$expired, $soldOut, $empty] as $hiddenPost) {
            $response->assertDontSee($hiddenPost->judul);
        }
    }

    public function test_catalog_hides_posts_that_already_have_a_claim(): void
    {
        [$recipient] = $this->recipientProfile();
        $donor = $this->donorProfile();

        $pendingClaimPost = $this->foodPost($donor, ['judul' => 'Ayam Sedang Diklaim']);
        $rejectedClaimPost = $this->foodPost($donor, ['judul' => 'Ayam Klaim Ditolak']);

        Claim::create([
            'post_id' => $pendingClaimPost->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => 1,
            'status' => 'pending',
            'tanggal_klaim' => today(),
        ]);
        Claim::create([
            'post_id' => $rejectedClaimPost->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => 1,
            'status' => 'rejected',
            'tanggal_klaim' => today(),
        ]);

        $response = $this->actingAs($recipient->user)->get(route('recipient.catalog.index'));

        $response
            ->assertOk()
            ->assertDontSee($pendingClaimPost->judul)
            ->assertDontSee($rejectedClaimPost->judul);
    }

    public function test_catalog_does_not_expose_a_nutrition_category_filter(): void
    {
        [$recipient] = $this->recipientProfile();
        $donor = $this->donorProfile();
        $firstPost = $this->foodPost($donor, ['judul' => 'Telur Balado']);
        $secondPost = $this->foodPost($donor, ['judul' => 'Sup Bayam']);

        $response = $this->actingAs($recipient->user)->get(route('recipient.catalog.index', [
            'category_id' => 1,
        ]));

        $response
            ->assertOk()
            ->assertSee($firstPost->judul)
            ->assertSee($secondPost->judul)
            ->assertDontSee('Kategori gizi')
            ->assertDontSee('name="category_id"', false);
    }

    public function test_catalog_filters_are_always_visible_and_map_is_on_the_left(): void
    {
        [$recipient] = $this->recipientProfile();
        $donor = $this->donorProfile();
        $this->foodPost($donor, ['judul' => 'Nasi Filter Terlihat']);

        $this->actingAs($recipient->user)
            ->get(route('recipient.catalog.index'))
            ->assertOk()
            ->assertSee('id="catalog-filters"', false)
            ->assertSee('Filter diterapkan pada katalog dan peta.')
            ->assertSee('Jenis donatur')
            ->assertSee('Radius')
            ->assertDontSee('filtersOpen')
            ->assertSee('lg:order-1', false)
            ->assertSee('lg:order-2', false)
            ->assertSee('lg:grid-cols-[minmax(0,1fr)_minmax(0,27rem)]', false);
    }

    public function test_catalog_post_card_has_a_detail_button_and_modal(): void
    {
        [$recipient] = $this->recipientProfile();
        $donor = $this->donorProfile();
        $foodPost = $this->foodPost($donor, ['judul' => 'Nasi Detail']);

        $this->actingAs($recipient->user)
            ->get(route('recipient.catalog.index'))
            ->assertOk()
            ->assertSee('Detail')
            ->assertSee('detail-toggle-'.$foodPost->id, false)
            ->assertSee('detail-modal-'.$foodPost->id, false)
            ->assertSee('Sumber: '.FoodSource::SisaKulinerKomersial->value);
    }

    public function test_catalog_can_be_searched_by_food_donor_or_location(): void
    {
        [$recipient] = $this->recipientProfile();
        $donor = $this->donorProfile();
        $otherDonor = $this->donorProfile();
        $otherDonor->update(['nama_usaha' => 'Dapur Berkah']);

        $matchingTitle = $this->foodPost($donor, [
            'judul' => 'Nasi Ayam Bakar',
            'alamat' => 'Jl. Melati',
        ]);
        $matchingDonor = $this->foodPost($otherDonor, [
            'judul' => 'Sup Sayur',
            'alamat' => 'Jl. Kenanga',
        ]);
        $matchingAddress = $this->foodPost($donor, [
            'judul' => 'Buah Potong',
            'alamat' => 'Gedung Serbaguna Melati',
        ]);
        $notMatching = $this->foodPost($donor, [
            'judul' => 'Roti Gandum',
            'alamat' => 'Jl. Anggrek',
        ]);

        $this->actingAs($recipient->user)
            ->get(route('recipient.catalog.index', ['q' => 'ayam']))
            ->assertOk()
            ->assertSee($matchingTitle->judul)
            ->assertDontSee($matchingDonor->judul)
            ->assertDontSee($notMatching->judul);

        $this->actingAs($recipient->user)
            ->get(route('recipient.catalog.index', ['q' => 'Dapur Berkah']))
            ->assertOk()
            ->assertSee($matchingDonor->judul)
            ->assertDontSee($notMatching->judul);

        $this->actingAs($recipient->user)
            ->get(route('recipient.catalog.index', ['q' => 'Melati']))
            ->assertOk()
            ->assertSee($matchingTitle->judul)
            ->assertSee($matchingAddress->judul)
            ->assertDontSee($notMatching->judul);
    }

    public function test_catalog_can_be_filtered_by_radius(): void
    {
        [$recipient] = $this->recipientProfile(['lat' => -6.2, 'lng' => 106.8]);
        $donor = $this->donorProfile();

        $nearPost = $this->foodPost($donor, [
            'judul' => 'Nasi Dalam Radius',
            'lat' => -6.21,
            'lng' => 106.81,
        ]);
        $farPost = $this->foodPost($donor, [
            'judul' => 'Nasi Luar Radius',
            'lat' => -6.4,
            'lng' => 107.0,
        ]);

        $response = $this->actingAs($recipient->user)->get(route('recipient.catalog.index', [
            'radius_km' => 5,
        ]));

        $response
            ->assertOk()
            ->assertSee($nearPost->judul)
            ->assertDontSee($farPost->judul)
            ->assertSee('Radius 5 km');
    }

    public function test_radius_filter_is_ignored_without_recipient_location(): void
    {
        [$recipient] = $this->recipientProfile(['lat' => null, 'lng' => null]);
        $donor = $this->donorProfile();
        $foodPost = $this->foodPost($donor, [
            'judul' => 'Nasi Tetap Tampil',
            'lat' => -6.4,
            'lng' => 107.0,
        ]);

        $response = $this->actingAs($recipient->user)->get(route('recipient.catalog.index', [
            'radius_km' => 5,
        ]));

        $response
            ->assertOk()
            ->assertSee($foodPost->judul)
            ->assertDontSee('Radius 5 km');
    }

    public function test_catalog_header_uses_real_daily_claim_data(): void
    {
        [$recipient] = $this->recipientProfile();
        $donor = $this->donorProfile();
        $foodPost = $this->foodPost($donor);

        Claim::create([
            'jumlah_porsi' => 4,
            'status' => 'menunggu',
            'tanggal_klaim' => now()->toDateString(),
            'post_id' => $foodPost->id,
            'recipient_id' => $recipient->id,
        ]);

        $this->actingAs($recipient->user)
            ->get(route('recipient.catalog.index'))
            ->assertOk()
            ->assertSee('Klaim hari ini')
            ->assertSee('4 porsi');
    }

    public function test_catalog_can_be_filtered_by_donor_type(): void
    {
        [$recipient] = $this->recipientProfile();
        $donor = $this->donorProfile();

        $matchingPost = $this->foodPost($donor, [
            'judul' => 'Makanan Program MBG',
            'sumber_makanan' => FoodSource::SisaProgramMbg->value,
        ]);
        $otherPost = $this->foodPost($donor, [
            'judul' => 'Makanan Kuliner',
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        $response = $this->actingAs($recipient->user)->get(route('recipient.catalog.index', [
            'sumber_makanan' => FoodSource::SisaProgramMbg->value,
        ]));

        $response
            ->assertOk()
            ->assertSee($matchingPost->judul)
            ->assertDontSee($otherPost->judul)
            ->assertSee(FoodSource::SisaProgramMbg->value);
    }

    public function test_catalog_only_offers_the_two_food_source_filters(): void
    {
        [$recipient] = $this->recipientProfile();
        $this->foodPost($this->donorProfile());

        $this->actingAs($recipient->user)
            ->get(route('recipient.catalog.index'))
            ->assertOk()
            ->assertViewHas('donorTypes', [
                FoodSource::SisaKulinerKomersial->value,
                FoodSource::SisaProgramMbg->value,
            ])
            ->assertSee('name="sumber_makanan"', false)
            ->assertDontSee('name="jenis_usaha"', false);
    }

    public function test_catalog_shows_live_quota_and_hides_claim_buttons_when_exhausted(): void
    {
        [$recipient] = $this->recipientProfile();
        $donor = $this->donorProfile();
        $foodPost = $this->foodPost($donor, ['judul' => 'Nasi Sudah Diklaim']);
        $unclaimedPost = $this->foodPost($donor, ['judul' => 'Nasi Belum Diklaim']);

        foreach (range(1, 3) as $index) {
            Claim::create([
                'jumlah_porsi' => 1,
                'status' => 'menunggu',
                'tanggal_klaim' => today(),
                'post_id' => $foodPost->id,
                'recipient_id' => $recipient->id,
            ]);
        }

        $response = $this->actingAs($recipient->user)->get(route('recipient.catalog.index'));

        $response
            ->assertOk()
            ->assertSee('Kuota harian')
            ->assertSee('0/3 tersisa')
            ->assertSee($unclaimedPost->judul)
            ->assertSee('Kuota habis')
            ->assertDontSee('Klaim Porsi');
    }

    public function test_catalog_map_payload_contains_pickup_details(): void
    {
        [$recipient] = $this->recipientProfile();
        $donor = $this->donorProfile();
        $foodPost = $this->foodPost($donor, [
            'sumber_makanan' => FoodSource::SisaProgramMbg->value,
            'lokasi_penjemputan' => 'Gudang belakang',
            'catatan_kurir' => 'Hubungi satpam',
        ]);

        $response = $this->actingAs($recipient->user)->get(route('recipient.catalog.index'));

        $response
            ->assertOk()
            ->assertSee('Titik jemput: Gudang belakang')
            ->assertViewHas('mapPosts', function ($mapPosts) use ($foodPost): bool {
                $post = $mapPosts->firstWhere('id', $foodPost->id);

                $this->assertNotNull($post);
                $this->assertSame(FoodSource::SisaProgramMbg->value, $post['sumber']);
                $this->assertSame('Gudang belakang', $post['lokasi']);
                $this->assertSame('Hubungi satpam', $post['catatan']);
                $this->assertSame($foodPost->batas_konsumsi->format('d M Y, H:i'), $post['batas_konsumsi']);

                return true;
            });
    }

    public function test_catalog_formats_deadline_in_asia_jakarta(): void
    {
        [$recipient] = $this->recipientProfile();
        $deadline = now()->addDay()->setTime(8, 30);
        $expectedDeadline = $deadline->format('d M Y, H:i');
        $foodPost = $this->foodPost($this->donorProfile(), ['batas_konsumsi' => $deadline]);

        $this->actingAs($recipient->user)
            ->get(route('recipient.catalog.index'))
            ->assertOk()
            ->assertSee($expectedDeadline)
            ->assertViewHas('mapPosts', function ($mapPosts) use ($foodPost, $expectedDeadline): bool {
                $post = $mapPosts->firstWhere('id', $foodPost->id);

                $this->assertNotNull($post);
                $this->assertSame($expectedDeadline, $post['batas_konsumsi']);

                return true;
            });
    }

    public function test_catalog_orders_posts_by_nearest_distance(): void
    {
        [$recipient] = $this->recipientProfile(['lat' => -6.2, 'lng' => 106.8]);
        $donor = $this->donorProfile();

        $farPost = $this->foodPost($donor, [
            'judul' => 'Nasi Paling Jauh',
            'lat' => -6.4,
            'lng' => 107.0,
            'batas_konsumsi' => now()->addHour(),
        ]);
        $nearPost = $this->foodPost($donor, [
            'judul' => 'Nasi Paling Dekat',
            'lat' => -6.21,
            'lng' => 106.81,
            'batas_konsumsi' => now()->addHours(4),
        ]);

        $response = $this->actingAs($recipient->user)->get(route('recipient.catalog.index'));

        $response
            ->assertOk()
            ->assertSeeInOrder([$nearPost->judul, $farPost->judul]);
    }

    public function test_catalog_falls_back_to_deadline_when_recipient_has_no_location(): void
    {
        [$recipient] = $this->recipientProfile(['lat' => null, 'lng' => null]);
        $donor = $this->donorProfile();

        $laterPost = $this->foodPost($donor, [
            'judul' => 'Sayur Batas Lama',
            'batas_konsumsi' => now()->addHours(4),
        ]);
        $earlierPost = $this->foodPost($donor, [
            'judul' => 'Sayur Batas Dekat',
            'batas_konsumsi' => now()->addHour(),
        ]);

        $response = $this->actingAs($recipient->user)->get(route('recipient.catalog.index'));

        $response
            ->assertOk()
            ->assertSee('Lokasi lembaga belum diatur.')
            ->assertSeeInOrder([$earlierPost->judul, $laterPost->judul]);
    }

    public function test_catalog_is_only_accessible_to_active_recipients(): void
    {
        $this->get(route('recipient.catalog.index'))->assertRedirect(route('login'));

        $donor = User::factory()->create([
            'role' => Role::Donor,
            'status_akun' => 'aktif',
        ]);
        $administrator = User::factory()->create([
            'role' => Role::Administrator,
            'status_akun' => 'aktif',
        ]);
        $inactiveRecipient = User::factory()->create([
            'role' => Role::Penerima,
            'status_akun' => 'menunggu',
        ]);

        $this->actingAs($donor)
            ->get(route('recipient.catalog.index'))
            ->assertForbidden();

        $this->actingAs($administrator)
            ->get(route('recipient.catalog.index'))
            ->assertForbidden();

        $this->actingAs($inactiveRecipient)
            ->get(route('recipient.catalog.index'))
            ->assertRedirect(route('login'));
    }

    public function test_expiry_command_marks_posts_that_passed_their_deadline(): void
    {
        $donor = $this->donorProfile();

        $availablePast = $this->foodPost($donor, [
            'judul' => 'Belum Ditandai',
            'batas_konsumsi' => now()->subMinute(),
        ]);
        $soldOutPast = $this->foodPost($donor, [
            'judul' => 'Habis Lewat Waktu',
            'status' => FoodPostStatus::Habis,
            'batas_konsumsi' => now()->subMinute(),
        ]);
        $futurePost = $this->foodPost($donor, [
            'judul' => 'Masih Aman',
            'batas_konsumsi' => now()->addHour(),
        ]);
        $alreadyExpired = $this->foodPost($donor, [
            'judul' => 'Sudah Kedaluwarsa',
            'status' => FoodPostStatus::Kedaluwarsa,
            'batas_konsumsi' => now()->subHour(),
        ]);

        $this->artisan('food-posts:expire')->assertSuccessful();

        $this->assertSame(FoodPostStatus::Kedaluwarsa, $availablePast->fresh()->status);
        $this->assertSame(FoodPostStatus::Kedaluwarsa, $soldOutPast->fresh()->status);
        $this->assertSame(FoodPostStatus::Tersedia, $futurePost->fresh()->status);
        $this->assertSame(FoodPostStatus::Kedaluwarsa, $alreadyExpired->fresh()->status);
    }

    public function test_expiry_command_is_scheduled_every_minute(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'food-posts:expire'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
    }

    public function test_food_category_seeder_is_idempotent(): void
    {
        $this->seed(FoodCategorySeeder::class);
        $this->seed(FoodCategorySeeder::class);

        $this->assertDatabaseCount('food_categories', 6);
        $this->assertDatabaseHas('food_categories', ['nama_kategori' => 'Karbohidrat']);
        $this->assertDatabaseHas('food_categories', ['nama_kategori' => 'Protein']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: RecipientProfile, 1: User}
     */
    private function recipientProfile(array $overrides = []): array
    {
        $user = User::factory()->create([
            'role' => Role::Penerima,
            'status_akun' => 'aktif',
        ]);

        $profile = $user->recipientProfile()->create(array_merge([
            'nama_lembaga' => fake()->unique()->company(),
            'jenis_lembaga' => 'Panti Asuhan',
            'alamat' => 'Jl. Penerima',
            'lat' => -6.2,
            'lng' => 106.8,
        ], $overrides));

        return [$profile, $user];
    }

    private function donorProfile(): DonorProfile
    {
        $user = User::factory()->create([
            'role' => Role::Donor,
            'status_akun' => 'aktif',
        ]);

        return $user->donorProfile()->create([
            'nama_usaha' => fake()->unique()->company(),
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor',
            'lat' => -6.2,
            'lng' => 106.8,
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
}
