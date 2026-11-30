<?php

namespace Tests\Browser;

use App\Enums\FoodPostStatus;
use App\Enums\FoodSource;
use App\Enums\Role;
use App\Models\FoodPost;
use App\Models\User;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Assert;
use Tests\DuskTestCase;

class KatalogPanganTest extends DuskTestCase
{
    public function test_penerima_dapat_membuka_katalog_pangan(): void
    {
        [$recipientUser] = $this->createRecipient();

        $this->browse(function (Browser $browser) use ($recipientUser) {
            $browser->loginAs($recipientUser)
                ->visit('/penerima/katalog')
                ->pause(3000)
                ->pause(3000)
                ->assertPathIs('/penerima/katalog')
                ->assertSee('Katalog Peta Pangan')
                ->assertPresent('#catalog-search')
                ->assertPresent('#catalog-filters')
                ->assertPresent('#radius_km')
                ->assertDontSee('Kategori Gizi')
                ->assertDontSee('Semua Kategori')
                ->assertPresent('#food-catalog-map')
                ->pause(4000);
        });
    }

    public function test_katalog_menampilkan_postingan_tersedia(): void
    {
        [$recipientUser] = $this->createRecipient();
        [, $donorProfile] = $this->createDonor();
        $token = uniqid();
        $title = 'Nasi Tersedia '.$token;

        FoodPost::create([
            'judul' => $title,
            'deskripsi' => 'Tersedia',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Tersedia',
            'lat' => -6.201,
            'lng' => 106.801,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        $this->browse(function (Browser $browser) use ($recipientUser, $token, $title) {
            $browser->loginAs($recipientUser)
                ->visit('/penerima/katalog?q='.urlencode($token))
                ->waitForText($title)
                ->pause(3000)
                ->assertSee($title)
                ->assertSee('donasi aktif')
                ->pause(4000);
        });
    }

    public function test_penerima_dapat_mencari_makanan_berdasarkan_kata_kunci(): void
    {
        [$recipientUser] = $this->createRecipient();
        [, $donorProfile] = $this->createDonor();
        $token = uniqid();
        $matchingTitle = 'Nasi Ayam Bakar '.$token;
        $otherTitle = 'Roti Gandum '.uniqid();

        FoodPost::create([
            'judul' => $matchingTitle,
            'deskripsi' => 'Ayam bakar spesial',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Melati',
            'lat' => -6.202,
            'lng' => 106.802,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        FoodPost::create([
            'judul' => $otherTitle,
            'deskripsi' => 'Roti sehat',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Anggrek',
            'lat' => -6.203,
            'lng' => 106.803,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        $this->browse(function (Browser $browser) use ($recipientUser, $token, $matchingTitle, $otherTitle) {
            $browser->loginAs($recipientUser)
                ->visit('/penerima/katalog')
                ->type('q', $token)
                ->press('Cari')
                ->waitForText($matchingTitle)
                ->assertSee($matchingTitle)
                ->assertDontSee($otherTitle)
                ->pause(4000);
        });
    }

    public function test_katalog_tidak_memiliki_filter_kategori_dan_filter_selalu_terlihat(): void
    {
        [$recipientUser] = $this->createRecipient();

        $this->browse(function (Browser $browser) use ($recipientUser) {
            $browser->loginAs($recipientUser)
                ->visit('/penerima/katalog')
                ->pause(3000)
                ->pause(3000)
                ->assertPresent('#catalog-filters')
                ->assertDontSee('Kategori Gizi')
                ->assertDontSee('Semua Kategori')
                ->assertSourceMissing('id="category_id"')
                ->assertSee('Jenis donatur', true)
                ->assertSee('Radius', true)
                ->assertSee('Terapkan', true)
                ->pause(4000);
        });
    }

    public function test_katalog_menampilkan_tombol_detail_dan_modal(): void
    {
        [$recipientUser] = $this->createRecipient();
        [, $donorProfile] = $this->createDonor();
        $token = uniqid();
        $title = 'Detail Dusk '.$token;

        $foodPost = FoodPost::create([
            'judul' => $title,
            'deskripsi' => 'Makanan untuk modal detail',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'sumber_makanan' => FoodSource::SisaProgramMbg->value,
            'alamat' => 'Jl. Detail',
            'lat' => -6.201,
            'lng' => 106.801,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
        ]);

        $this->browse(function (Browser $browser) use ($recipientUser, $foodPost, $token, $title) {
            $browser->loginAs($recipientUser)
                ->visit('/penerima/katalog?q='.urlencode($token))
                ->waitForText($title)
                ->click('[dusk="detail-toggle-'.$foodPost->id.'"]')
                ->waitFor('#detail-modal-'.$foodPost->id)
                ->assertSeeIn('#detail-modal-'.$foodPost->id, 'Detail makanan', true)
                ->assertSee($title)
                ->assertSee(FoodSource::SisaProgramMbg->value)
                ->assertSee('Titik jemput')
                ->pause(4000);
        });
    }

    public function test_penerima_dapat_menggunakan_filter_radius_lokasi(): void
    {
        [$recipientUser, $recipientProfile] = $this->createRecipient(['lat' => -6.2, 'lng' => 106.8]);
        [, $donorProfile] = $this->createDonor();
        $token = uniqid();
        $nearTitle = 'Nasi Dalam Radius '.$token;
        $farTitle = 'Nasi Luar Radius '.$token;

        FoodPost::create([
            'judul' => $nearTitle,
            'deskripsi' => 'Dekat',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Dekat',
            'lat' => -6.21,
            'lng' => 106.81,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        FoodPost::create([
            'judul' => $farTitle,
            'deskripsi' => 'Jauh',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Jauh',
            'lat' => -6.4,
            'lng' => 107.0,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        $this->browse(function (Browser $browser) use ($recipientUser, $token, $nearTitle, $farTitle) {
            $browser->loginAs($recipientUser)
                ->visit('/penerima/katalog?q='.urlencode($token))
                ->pause(3000)
                ->pause(3000)
                ->select('radius_km', '5')
                ->pause(2000)
                ->press('Terapkan')
                ->pause(3000)
                ->assertQueryStringHas('radius_km', '5')
                ->waitForText($nearTitle)
                ->pause(3000)
                ->assertSee($nearTitle)
                ->assertDontSee($farTitle)
                ->assertScript("document.querySelector('[dusk=\"map-radius\"]').innerText.includes('Radius 5 km')", true)
                ->pause(4000);
        });
    }

    public function test_katalog_hanya_menampilkan_makanan_memenuhi_kriteria(): void
    {
        [$recipientUser] = $this->createRecipient(['lat' => -6.2, 'lng' => 106.8]);
        [, $donorProfile] = $this->createDonor();
        $token = uniqid();
        $availableNearTitle = 'Tersedia Dekat '.$token;
        $availableFarTitle = 'Tersedia Jauh '.$token;
        $expiredTitle = 'Kedaluwarsa '.$token;
        $soldOutTitle = 'Habis '.$token;

        FoodPost::create([
            'judul' => $availableNearTitle,
            'deskripsi' => 'OK',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Dekat',
            'lat' => -6.21,
            'lng' => 106.81,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        FoodPost::create([
            'judul' => $availableFarTitle,
            'deskripsi' => 'Jauh',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Jauh',
            'lat' => -6.4,
            'lng' => 107.0,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        FoodPost::create([
            'judul' => $expiredTitle,
            'deskripsi' => 'Lewat',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Lewat',
            'lat' => -6.21,
            'lng' => 106.81,
            'batas_konsumsi' => now()->subMinute(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        FoodPost::create([
            'judul' => $soldOutTitle,
            'deskripsi' => 'Habis',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 0,
            'alamat' => 'Jl. Habis',
            'lat' => -6.21,
            'lng' => 106.81,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Habis,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        $this->browse(function (Browser $browser) use ($recipientUser, $token, $availableNearTitle, $availableFarTitle, $expiredTitle, $soldOutTitle) {
            $browser->loginAs($recipientUser)
                ->visit('/penerima/katalog?q='.urlencode($token))
                ->select('radius_km', '5')
                ->press('Terapkan')
                ->waitForText($availableNearTitle)
                ->assertSee($availableNearTitle)
                ->assertDontSee($availableFarTitle)
                ->assertDontSee($expiredTitle)
                ->assertDontSee($soldOutTitle)
                ->pause(4000);
        });
    }

    public function test_peta_menampilkan_lokasi_postingan_makanan(): void
    {
        [$recipientUser] = $this->createRecipient();
        [, $donorProfile] = $this->createDonor();
        $token = uniqid();
        $title = 'Postingan Peta '.$token;

        FoodPost::create([
            'judul' => $title,
            'deskripsi' => 'Untuk peta',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Peta',
            'lat' => -6.22,
            'lng' => 106.82,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        $this->browse(function (Browser $browser) use ($recipientUser, $token, $title) {
            $browser->loginAs($recipientUser)
                ->visit('/penerima/katalog?q='.urlencode($token))
                ->pause(3000)
                ->waitForText($title)
                ->assertPresent('#food-catalog-map')
                ->assertScript("document.querySelector('[dusk=\"map-summary\"]').innerText.includes('1 titik makanan')", true)
                ->pause(3000);

            $markerCount = $browser->script('return document.querySelectorAll(".leaflet-marker-icon").length;');
            Assert::assertGreaterThan(0, $markerCount[0] ?? 0);
            $browser->pause(4000);
        });
    }

    public function test_katalog_mengurutkan_berdasarkan_jarak_dan_batas_konsumsi(): void
    {
        [$recipientUser, $recipientProfile] = $this->createRecipient(['lat' => -6.2, 'lng' => 106.8]);
        [, $donorProfile] = $this->createDonor();

        $token = uniqid();
        $nearSoonTitle = 'Dekat Segera '.$token;
        $nearLaterTitle = 'Dekat Nanti '.$token;
        $farTitle = 'Jauh '.$token;

        FoodPost::create([
            'judul' => $nearSoonTitle,
            'deskripsi' => 'Dekat segera',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Dekat',
            'lat' => -6.21,
            'lng' => 106.81,
            'batas_konsumsi' => now()->addHours(2),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        FoodPost::create([
            'judul' => $nearLaterTitle,
            'deskripsi' => 'Dekat nanti',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Dekat',
            'lat' => -6.21,
            'lng' => 106.81,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        FoodPost::create([
            'judul' => $farTitle,
            'deskripsi' => 'Jauh',
            'foto' => 'food-posts/test.jpg',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Jauh',
            'lat' => -6.4,
            'lng' => 107.0,
            'batas_konsumsi' => now()->addMinutes(30),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donorProfile->id,
            'sumber_makanan' => FoodSource::SisaKulinerKomersial->value,
        ]);

        $this->browse(function (Browser $browser) use ($recipientUser, $token, $nearSoonTitle, $nearLaterTitle, $farTitle) {
            $browser->loginAs($recipientUser)
                ->visit('/penerima/katalog?q='.urlencode($token))
                ->pause(3000)
                ->pause(3000)
                ->waitForText($nearSoonTitle)
                ->pause(3000);

            $orderedTitles = $browser->script('return Array.from(document.querySelectorAll("article h2")).map(function (element) { return element.textContent.trim(); });');
            Assert::assertSame(
                [$nearSoonTitle, $nearLaterTitle, $farTitle],
                array_slice($orderedTitles[0] ?? [], 0, 3)
            );

            $browser->pause(4000);
        });
    }

    private function createDonor(): array
    {
        $user = User::factory()->create([
            'email' => 'donor-'.uniqid().'@example.com',
            'role' => Role::Donor,
            'status_akun' => 'aktif',
        ]);

        $profile = $user->donorProfile()->create([
            'nama_usaha' => 'Usaha '.uniqid(),
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor No. 1, Jakarta',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);

        return [$user, $profile];
    }

    private function createRecipient(array $overrides = []): array
    {
        $user = User::factory()->create([
            'email' => 'penerima-'.uniqid().'@example.com',
            'role' => Role::Penerima,
            'status_akun' => 'aktif',
        ]);

        $profile = $user->recipientProfile()->create(array_merge([
            'nama_lembaga' => 'Lembaga '.uniqid(),
            'jenis_lembaga' => 'Panti Asuhan',
            'alamat' => 'Jl. Penerima No. 2, Jakarta',
            'lat' => -6.21,
            'lng' => 106.81,
        ], $overrides));

        return [$user, $profile];
    }
}
