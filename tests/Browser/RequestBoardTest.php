<?php

namespace Tests\Browser;

use App\Enums\FoodRequestStatus;
use App\Enums\Role;
use App\Enums\UrgencyLevel;
use App\Models\DonorProfile;
use App\Models\FoodCategory;
use App\Models\FoodRequest;
use App\Models\RecipientProfile;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class RequestBoardTest extends DuskTestCase
{
    private static int $seq = 0;

    private function uniqueEmail(string $prefix): string
    {
        self::$seq++;

        return sprintf('%s-%d-%d-%s@example.com', strtolower($prefix), time(), self::$seq, strtolower(Str::random(4)));
    }

    private function uniqueName(string $base): string
    {
        self::$seq++;

        return sprintf('%s %d-%d-%s', $base, time(), self::$seq, strtolower(Str::random(4)));
    }

    /**
     * Penerima mendaftar dan login melalui GUI, akun diaktifkan via DB, lalu membuat 2 permintaan kebutuhan makanan.
     */
    public function test_penerima_can_create_food_request_from_request_board(): void
    {
        $category = FoodCategory::create(['nama_kategori' => 'Nasi & Lauk '.strtolower(Str::random(8))]);
        $fixture = base_path('tests/Browser/fixtures/legalitas.pdf');
        $email = $this->uniqueEmail('penerima');
        $namaLembaga = $this->uniqueName('Panti Asuhan Harapan');
        $token = strtolower(Str::random(10));
        $firstTitle = 'Nasi Kotak untuk Anak Panti '.$token;
        $secondTitle = 'Permintaan Bantuan Pangan Mendesak '.$token;

        $this->browse(function (Browser $browser) use ($category, $fixture, $email, $namaLembaga, $firstTitle, $secondTitle) {
            $browser->logout()
                ->visit('/register')
                ->assertSee('Buat akun');

            $browser->script("document.querySelector('input[name=\"role\"][value=\"penerima\"]').click();");

            $browser->type('@register-nama', 'Pengurus Panti Harapan')
                ->type('@register-email', $email)
                ->type('@register-no-hp', '081234567891')
                ->type('@register-password', 'Password123!')
                ->type('@register-password-confirmation', 'Password123!')
                ->press('@register-next')
                ->pause(500)
                ->assertVisible('@register-nama-lembaga')
                ->type('@register-nama-lembaga', $namaLembaga)
                ->type('@register-jenis-lembaga', 'Panti Asuhan')
                ->type('@register-alamat', 'Jl. Penerima No. 2, Jakarta')
                ->select('@register-jenis-dokumen', 'nib')
                ->attach('dokumen', $fixture)
                ->press('@register-submit')
                ->waitForText('Pendaftaran berhasil. Lengkapi dokumen Anda agar proses verifikasi bisa dilanjutkan.')
                ->assertPathIs('/login');

            User::where('email', $email)->update(['status_akun' => 'aktif']);

            $browser->type('@login-email', $email)
                ->type('@login-password', 'Password123!')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/penerima')
                ->visit('/recipient/requests')
                ->assertSee('Siarkan Kebutuhan Pangan')
                ->press('Buat Permintaan Kebutuhan')
                ->waitFor('#judul')
                ->type('judul', $firstTitle)
                ->select('category_id', (string) $category->id)
                ->clear('jumlah_porsi')
                ->type('jumlah_porsi', '30')
                ->select('urgency_level', UrgencyLevel::Darurat->value)
                ->select('metode_penerimaan', 'diantar_kurir')
                ->type('deskripsi', 'Makanan halal tanpa pedas.')
                ->press('Siarkan ke Request Board')
                ->waitForText('Permintaan kebutuhan makanan berhasil disiarkan ke Request Board')
                ->assertPathIs('/recipient/requests')
                ->assertSee($firstTitle)
                ->assertSee('30 porsi dibutuhkan');

            $browser->press('Buat Permintaan Kebutuhan')
                ->waitFor('#judul')
                ->type('judul', $secondTitle)
                ->select('category_id', (string) $category->id)
                ->clear('jumlah_porsi')
                ->type('jumlah_porsi', '20')
                ->select('urgency_level', UrgencyLevel::Mendesak->value)
                ->select('metode_penerimaan', 'fleksibel')
                ->type('deskripsi', 'Kebutuhan pangan tambahan untuk panti.')
                ->press('Siarkan ke Request Board')
                ->waitForText('Permintaan kebutuhan makanan berhasil disiarkan ke Request Board')
                ->assertPathIs('/recipient/requests')
                ->assertSee($secondTitle)
                ->assertSee('20 porsi dibutuhkan')
                ->logout();
        });
    }

    /**
     * Donor login melalui GUI dan memenuhi permintaan yang dibuat test ini sendiri.
     */
    public function test_donor_can_fulfil_open_request_on_request_board(): void
    {
        [, $recipientProfile] = $this->createRecipient();
        [$donorUser] = $this->createDonor();
        $foodRequest = $this->createRequest($recipientProfile, 'Nasi Kotak untuk Anak Panti '.strtolower(Str::random(8)));

        $this->browse(function (Browser $browser) use ($donorUser, $foodRequest) {
            $browser->logout()
                ->visit('/login')
                ->type('@login-email', $donorUser->email)
                ->type('@login-password', 'password')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/donor')
                ->visit('/donor/requests?q='.urlencode($foodRequest->judul))
                ->assertSee('Papan Kebutuhan Pangan Penerima')
                ->assertSee($foodRequest->judul)
                ->press('Penuhi Kebutuhan Ini')
                ->waitFor("#post_id_{$foodRequest->id}")
                ->press('Konfirmasi Pemenuhan')
                ->waitForText('Terima kasih! Anda berhasil merespons kebutuhan makanan ini')
                ->assertPathIs('/donor/requests')
                ->assertSee('Sedang Diproses')
                ->logout();
        });

        $this->assertSame(FoodRequestStatus::InProgress, $foodRequest->fresh()->status);
    }

    /**
     * Administrator login melalui GUI dan menutup permintaan yang dibuat test ini sendiri.
     */
    public function test_administrator_can_view_and_moderate_request_board(): void
    {
        [, $recipientProfile] = $this->createRecipient();
        $admin = User::factory()->create([
            'role' => Role::Administrator,
            'status_akun' => 'aktif',
        ]);
        $foodRequest = $this->createRequest($recipientProfile, 'Permintaan Bantuan Pangan Mendesak '.strtolower(Str::random(8)));

        $this->browse(function (Browser $browser) use ($admin, $foodRequest) {
            $browser->logout()
                ->visit('/login')
                ->type('@login-email', $admin->email)
                ->type('@login-password', 'password')
                ->press('@login-submit')
                ->waitForLocation('/dashboard/admin')
                ->visit('/admin/requests?q='.urlencode($foodRequest->judul))
                ->assertSee('Request Board')
                ->assertSee($foodRequest->judul)
                ->press('Tutup')
                ->acceptDialog()
                ->waitForText('Permintaan kebutuhan makanan berhasil ditutup oleh Administrator')
                ->assertPathIs('/admin/requests')
                ->assertSee('Dibatalkan')
                ->logout();
        });

        $this->assertSame(FoodRequestStatus::Cancelled, $foodRequest->fresh()->status);
    }

    /**
     * @return array{0: User, 1: RecipientProfile}
     */
    private function createRecipient(): array
    {
        $user = User::factory()->create([
            'email' => $this->uniqueEmail('penerima'),
            'nama' => $this->uniqueName('Penerima Request'),
            'role' => Role::Penerima,
            'status_akun' => 'aktif',
        ]);

        $profile = $user->recipientProfile()->create([
            'nama_lembaga' => $this->uniqueName('Panti Request'),
            'jenis_lembaga' => 'Panti Asuhan',
            'alamat' => 'Jl. Penerima No. 2, Jakarta',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);

        return [$user, $profile];
    }

    /**
     * @return array{0: User, 1: DonorProfile}
     */
    private function createDonor(): array
    {
        $user = User::factory()->create([
            'email' => $this->uniqueEmail('donor'),
            'nama' => $this->uniqueName('Donor Request'),
            'role' => Role::Donor,
            'status_akun' => 'aktif',
        ]);

        $profile = $user->donorProfile()->create([
            'nama_usaha' => $this->uniqueName('Resto Request'),
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor No. 1, Jakarta',
            'lat' => -6.21,
            'lng' => 106.81,
        ]);

        return [$user, $profile];
    }

    private function createRequest(RecipientProfile $recipientProfile, string $title): FoodRequest
    {
        $category = FoodCategory::firstOrCreate(['nama_kategori' => 'Nasi & Lauk']);

        return FoodRequest::create([
            'recipient_id' => $recipientProfile->id,
            'category_id' => $category->id,
            'judul' => $title,
            'deskripsi' => 'Kebutuhan pangan untuk pengujian Request Board.',
            'jumlah_porsi' => 20,
            'urgency_level' => UrgencyLevel::Mendesak->value,
            'metode_penerimaan' => 'fleksibel',
            'batas_waktu' => now()->addDay(),
            'status' => FoodRequestStatus::Open->value,
        ]);
    }
}
