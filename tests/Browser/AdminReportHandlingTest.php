<?php

namespace Tests\Browser;

use App\Enums\AccountStatus;
use App\Enums\FoodPostStatus;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\DonorProfile;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use App\Models\FoodReview;
use App\Models\InAppNotification;
use App\Models\RecipientProfile;
use App\Models\User;
use App\Services\ClaimFeedbackService;
use App\Support\ReportStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class AdminReportHandlingTest extends DuskTestCase
{
    /**
     * TC-14-01: admin membuka menu Laporan Makanan dari sidebar, mencari
     * laporan memakai tag unik, lalu meninjau laporan berstatus Baru.
     */
    public function test_tc_14_01_administrator_meninjau_laporan_baru_dari_sidebar(): void
    {
        $admin = $this->createAdmin();
        $tag = Str::lower(Str::random(6));
        $title = 'Nasi Laporan '.$tag;
        [$report, $donorUser, $recipientUser] = $this->createReport($title, [
            'komentar' => 'Laporan Dusk '.$tag.' menemukan makanan berbau asam.',
        ]);

        $this->browse(function (Browser $browser) use ($admin, $tag, $title, $report, $donorUser, $recipientUser): void {
            $browser->loginAs($admin)
                ->visit('/dashboard/admin')
                ->click('a[data-nav-label="laporan makanan"]')
                ->waitForLocation('/admin/reports')
                ->waitForText('Laporan Makanan Tidak Layak')
                ->assertSeeIn('@report-summary-menunggu', 'LAPORAN BARU')
                ->type('@report-search', $tag)
                ->press('@report-filter-submit')
                ->waitForText($title)
                ->assertSee($title)
                ->assertSee($donorUser->donorProfile->nama_usaha)
                ->assertSee($recipientUser->recipientProfile->nama_lembaga)
                ->assertSeeIn('@report-status-'.$report->id, 'Baru')
                ->click('@report-review-'.$report->id)
                ->waitForLocation('/admin/reports/'.$report->id)
                ->waitForText('Tinjau Laporan Makanan')
                ->assertSee('Laporan Dusk '.$tag.' menemukan makanan berbau asam.')
                ->assertSee($title)
                ->assertSee($donorUser->email)
                ->assertSee('Informasi Pelapor')
                ->assertDontSee($report->claim->kode_verifikasi);
        });
    }

    /**
     * TC-14-02: admin menandai laporan Diproses, mengisi tindak lanjut, lalu
     * menyelesaikannya; badge berubah menjadi Selesai dan tombol menjadi Detail.
     */
    public function test_tc_14_02_administrator_memproses_dan_menyelesaikan_laporan(): void
    {
        $admin = $this->createAdmin();
        $tag = Str::lower(Str::random(6));
        $title = 'Soto Laporan '.$tag;
        [$report, , $recipientUser] = $this->createReport($title, [
            'komentar' => 'Soto laporan '.$tag.' tidak matang sempurna.',
        ]);

        $followUp = 'Donatur dihubungi dan diminta memperbaiki kualitas makanan.';

        $this->browse(function (Browser $browser) use ($admin, $tag, $title, $report, $followUp): void {
            $browser->loginAs($admin)
                ->visit('/admin/reports/'.$report->id)
                ->waitForText('Tinjau Laporan Makanan')
                ->assertSeeIn('@report-status-badge', 'Baru')
                ->click('@report-mark-in-progress')
                ->waitForText('Laporan ditandai sedang diproses.')
                ->waitFor('@report-in-progress-note')
                ->assertSeeIn('@report-status-badge', 'Diproses')
                ->type('@report-follow-up', $followUp)
                ->click('@report-resolve')
                ->waitForText('Laporan berhasil diselesaikan.')
                ->assertPathIs('/admin/reports')
                ->visit('/admin/reports?q='.urlencode($tag))
                ->waitForText($title)
                ->assertSeeIn('@report-status-'.$report->id, 'Selesai')
                ->assertPresent('@report-detail-'.$report->id)
                ->assertMissing('@report-review-'.$report->id);
        });

        $report->refresh();

        $this->assertSame(ReportStatus::SELESAI, $report->status_penanganan);
        $this->assertSame($followUp, $report->tindak_lanjut);
        $this->assertSame(
            'Laporan Selesai Ditangani',
            InAppNotification::query()
                ->where('user_id', $recipientUser->id)
                ->orderByDesc('id')
                ->value('judul'),
        );
    }

    /**
     * TC-14-03: admin menyelesaikan laporan sambil memblokir akun donor.
     */
    public function test_tc_14_03_administrator_menyelesaikan_laporan_dan_memblokir_donor(): void
    {
        $admin = $this->createAdmin();
        $tag = Str::lower(Str::random(6));
        $title = 'Rendang Laporan '.$tag;
        [$report, $donorUser] = $this->createReport($title, [
            'komentar' => 'Rendang laporan '.$tag.' basi saat diterima.',
        ]);

        $sessionId = 'dusk-report-'.$donorUser->id;

        DB::table('sessions')->insert([
            'id' => $sessionId,
            'user_id' => $donorUser->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Dusk TC-14-03',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $this->browse(function (Browser $browser) use ($admin, $report): void {
            $browser->loginAs($admin)
                ->visit('/admin/reports/'.$report->id)
                ->waitForText('Tinjau Laporan Makanan')
                ->type('@report-follow-up', 'Pelanggaran terbukti berulang, akun donor diblokir.')
                ->check('@report-block-donor')
                ->click('@report-resolve')
                ->waitForDialog()
                ->acceptDialog()
                ->waitForText('Laporan berhasil diselesaikan dan akun donor diblokir.');
        });

        $this->assertSame(ReportStatus::SELESAI, $report->fresh()->status_penanganan);
        $this->assertSame(AccountStatus::Diblokir, $donorUser->fresh()->status_akun);
        $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);

        $notification = InAppNotification::query()
            ->where('user_id', $donorUser->id)
            ->where('judul', 'Akun Anda Diblokir')
            ->sole();

        $this->assertStringContainsString('Pelanggaran terbukti berulang', $notification->pesan);
    }

    /**
     * TC-14-04: admin menutup laporan sebagai tidak terbukti (A1).
     */
    public function test_tc_14_04_administrator_menutup_laporan_tidak_terbukti(): void
    {
        $admin = $this->createAdmin();
        $tag = Str::lower(Str::random(6));
        $title = 'Bubur Laporan '.$tag;
        [$report, $donorUser] = $this->createReport($title, [
            'komentar' => 'Bubur laporan '.$tag.' diduga tidak layak.',
        ]);

        $note = 'Pemeriksaan ulang tidak menemukan pelanggaran.';

        $this->browse(function (Browser $browser) use ($admin, $report, $note): void {
            $browser->loginAs($admin)
                ->visit('/admin/reports/'.$report->id)
                ->waitForText('Tinjau Laporan Makanan')
                ->type('@report-follow-up', $note)
                ->click('@report-dismiss')
                ->waitForText('Laporan ditutup sebagai tidak terbukti.')
                ->visit('/admin/reports/'.$report->id)
                ->waitForText('Detail Laporan Makanan')
                ->assertSee('Rekam Jejak Tindak Lanjut')
                ->assertSeeIn('@report-follow-up-result', ReportStatus::DISMISS_PREFIX.$note)
                ->assertMissing('@report-handling-form');
        });

        $report->refresh();

        $this->assertSame(ReportStatus::SELESAI, $report->status_penanganan);
        $this->assertTrue(ReportStatus::isDismissed($report->tindak_lanjut));
        $this->assertSame(AccountStatus::Aktif, $donorUser->fresh()->status_akun);
    }

    /**
     * TC-14-05: menekan Selesaikan tanpa tindak lanjut memunculkan pesan error.
     */
    public function test_tc_14_05_menyelesaikan_tanpa_tindak_lanjut_ditolak(): void
    {
        $admin = $this->createAdmin();
        $tag = Str::lower(Str::random(6));
        $title = 'Mie Laporan '.$tag;
        [$report] = $this->createReport($title, [
            'komentar' => 'Mie laporan '.$tag.' tidak layak dikonsumsi.',
        ]);

        $this->browse(function (Browser $browser) use ($admin, $report): void {
            $browser->loginAs($admin)
                ->visit('/admin/reports/'.$report->id)
                ->waitForText('Tinjau Laporan Makanan')
                ->click('@report-resolve')
                ->waitFor('@report-follow-up-error')
                ->assertSeeIn('@report-follow-up-error', 'Tindak lanjut wajib diisi.');
        });

        $this->assertSame(ReportStatus::MENUNGGU, $report->fresh()->status_penanganan);
        $this->assertNull($report->fresh()->tindak_lanjut);
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => Role::Administrator,
            'status_akun' => AccountStatus::Aktif,
        ]);
    }

    /**
     * @return array{0: User, 1: DonorProfile}
     */
    private function createDonor(string $label): array
    {
        $token = Str::lower(Str::random(10));

        $user = User::factory()->create([
            'email' => 'donor-'.$token.'@example.com',
            'role' => Role::Donor,
            'status_akun' => AccountStatus::Aktif,
        ]);

        $profile = DonorProfile::create([
            'user_id' => $user->id,
            'nama_usaha' => substr($label, 0, 60).' '.$token,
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
    private function createRecipient(string $label): array
    {
        $token = Str::lower(Str::random(10));

        $user = User::factory()->create([
            'email' => 'penerima-'.$token.'@example.com',
            'role' => Role::Penerima,
            'status_akun' => AccountStatus::Aktif,
        ]);

        $profile = RecipientProfile::create([
            'user_id' => $user->id,
            'nama_lembaga' => substr($label, 0, 60).' '.$token,
            'jenis_lembaga' => 'Panti Asuhan',
            'alamat' => 'Jl. Penerima No. 2, Jakarta',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);

        return [$user, $profile];
    }

    /**
     * Create one report with its donor, recipient, post, and completed claim.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{0: FoodReview, 1: User, 2: User}
     */
    private function createReport(string $title, array $overrides = []): array
    {
        [$donorUser, $donor] = $this->createDonor($title);
        [$recipientUser, $recipient] = $this->createRecipient($title);

        $category = FoodCategory::create([
            'nama_kategori' => 'Kategori '.Str::lower(Str::random(8)),
        ]);

        $post = FoodPost::create([
            'judul' => $title,
            'deskripsi' => 'Makanan siap santap untuk uji laporan.',
            'foto' => 'seed/placeholder.webp',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 5,
            'lokasi_penjemputan' => $donor->nama_usaha,
            'alamat' => $donor->alamat,
            'catatan_kurir' => null,
            'lat' => $donor->lat,
            'lng' => $donor->lng,
            'batas_konsumsi' => now()->addHours(8),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donor->id,
            'category_id' => $category->id,
        ]);

        $claim = Claim::create([
            'post_id' => $post->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => 1,
            'status' => 'completed',
            'metode_pengambilan' => Claim::METHOD_AMBIL_SENDIRI,
            'kode_verifikasi' => Str::upper(Str::random(6)),
            'tanggal_klaim' => today(),
            'approved_at' => now()->subHour(),
            'completed_at' => now(),
        ]);

        $report = FoodReview::create($overrides + [
            'claim_id' => $claim->id,
            'rating' => null,
            'komentar' => 'Laporan makanan tidak layak.',
            'jenis_feedback' => ClaimFeedbackService::JENIS_LAPORAN,
            'foto_bukti' => null,
            'status_penanganan' => ReportStatus::MENUNGGU,
            'tindak_lanjut' => null,
        ]);

        return [$report, $donorUser, $recipientUser];
    }
}
