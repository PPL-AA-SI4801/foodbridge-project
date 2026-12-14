<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\FoodPostStatus;
use App\Enums\NotificationType;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class ReportHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_donor_and_recipient_cannot_manage_reports(): void
    {
        [$donor, $donorUser] = $this->donorProfile();
        [$recipient, $recipientUser] = $this->recipientProfile();
        $report = $this->report($this->claim($recipient, $this->foodPost($donor)));

        foreach ([$donorUser, $recipientUser] as $actor) {
            $this->actingAs($actor)->get(route('admin.reports.index'))->assertForbidden();
            $this->actingAs($actor)->get(route('admin.reports.show', $report))->assertForbidden();
            $this->actingAs($actor)->patch(route('admin.reports.update', $report), [
                'aksi' => 'proses',
            ])->assertForbidden();
        }

        $this->assertSame(ReportStatus::MENUNGGU, $report->fresh()->status_penanganan);
    }

    public function test_index_only_lists_reports_and_supports_search_filter_and_summary(): void
    {
        $admin = $this->activeUser(Role::Administrator);
        [$donorA] = $this->donorProfile(['nama_usaha' => 'Dapur Laporan A']);
        [$donorB] = $this->donorProfile(['nama_usaha' => 'Dapur Laporan B']);
        [$recipientA] = $this->recipientProfile(['nama_lembaga' => 'Panti Pelapor A']);
        [$recipientB] = $this->recipientProfile(['nama_lembaga' => 'Panti Pelapor B']);

        $newReport = $this->report(
            $this->claim($recipientA, $this->foodPost($donorA, ['judul' => 'Nasi Aduan'])),
            ['komentar' => 'Nasi berbau asam.', 'status_penanganan' => ReportStatus::MENUNGGU],
        );
        $processingReport = $this->report(
            $this->claim($recipientA, $this->foodPost($donorA, ['judul' => 'Soto Aduan'])),
            ['komentar' => 'Soto tidak matang.', 'status_penanganan' => ReportStatus::DIPROSES],
        );
        $finishedReport = $this->report(
            $this->claim($recipientB, $this->foodPost($donorB, ['judul' => 'Roti Aduan'])),
            [
                'komentar' => 'Roti berjamur.',
                'status_penanganan' => ReportStatus::SELESAI,
                'tindak_lanjut' => 'Donatur sudah dihubungi.',
            ],
        );

        $reviewOnly = FoodReview::create([
            'claim_id' => $this->claim($recipientB, $this->foodPost($donorB, ['judul' => 'Makanan Ulasan']))->id,
            'rating' => 5,
            'komentar' => 'Ulasan tidak boleh muncul di laporan.',
            'jenis_feedback' => ClaimFeedbackService::JENIS_ULASAN,
            'status_penanganan' => null,
            'tindak_lanjut' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Nasi Aduan')
            ->assertSee('Soto Aduan')
            ->assertSee('Roti Aduan')
            ->assertSee('Dapur Laporan A')
            ->assertSee('Panti Pelapor B')
            ->assertDontSee('Makanan Ulasan')
            ->assertDontSee('Ulasan tidak boleh muncul di laporan.')
            ->assertSee('Laporan Baru')
            ->assertSee('Selesai Ditangani')
            ->assertViewHas('summary', function (array $summary): bool {
                return $summary['menunggu'] === 1
                    && $summary['diproses'] === 1
                    && $summary['selesai'] === 1
                    && $summary['total'] === 3;
            });

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['q' => 'Nasi Aduan']))
            ->assertOk()
            ->assertSee('Nasi Aduan')
            ->assertDontSee('Soto Aduan')
            ->assertDontSee('Roti Aduan');

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['q' => 'Dapur Laporan A']))
            ->assertOk()
            ->assertSee('Nasi Aduan')
            ->assertSee('Soto Aduan')
            ->assertDontSee('Roti Aduan');

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['q' => 'Panti Pelapor B']))
            ->assertOk()
            ->assertSee('Roti Aduan')
            ->assertDontSee('Nasi Aduan');

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['status' => ReportStatus::SELESAI]))
            ->assertOk()
            ->assertSee('Roti Aduan')
            ->assertDontSee('Nasi Aduan')
            ->assertDontSee('Soto Aduan');

        $this->assertNotNull($reviewOnly->fresh());
        $this->assertDatabaseMissing('food_reviews', ['id' => $newReport->id, 'jenis_feedback' => ClaimFeedbackService::JENIS_ULASAN]);
        $this->assertDatabaseMissing('food_reviews', ['id' => $processingReport->id, 'jenis_feedback' => ClaimFeedbackService::JENIS_ULASAN]);
        $this->assertDatabaseMissing('food_reviews', ['id' => $finishedReport->id, 'jenis_feedback' => ClaimFeedbackService::JENIS_ULASAN]);
    }

    public function test_show_returns_not_found_for_a_regular_review(): void
    {
        $admin = $this->activeUser(Role::Administrator);
        [$donor] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();
        $review = FoodReview::create([
            'claim_id' => $this->claim($recipient, $this->foodPost($donor))->id,
            'rating' => 5,
            'komentar' => 'Hanya ulasan biasa.',
            'jenis_feedback' => ClaimFeedbackService::JENIS_ULASAN,
            'status_penanganan' => null,
            'tindak_lanjut' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.show', $review))
            ->assertNotFound();

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $review), ['aksi' => 'proses'])
            ->assertNotFound();
    }

    public function test_report_detail_shows_investigation_data_without_claim_verification_code(): void
    {
        $admin = $this->activeUser(Role::Administrator);
        [$donor, $donorUser] = $this->donorProfile(['nama_usaha' => 'Dapur Bukti']);
        [$recipient, $recipientUser] = $this->recipientProfile(['nama_lembaga' => 'Panti Bukti']);
        $post = $this->foodPost($donor, ['judul' => 'Nasi Bukti']);
        $claim = $this->claim($recipient, $post, ['kode_verifikasi' => 'ZXY789']);
        $report = $this->report($claim, ['komentar' => 'Makanan berbau tidak sedap.']);

        $this->report(
            $this->claim($recipient, $this->foodPost($donor, ['judul' => 'Kasus Sebelumnya'])),
            [
                'status_penanganan' => ReportStatus::SELESAI,
                'tindak_lanjut' => 'Terbukti dan donor diberi peringatan.',
            ],
        );
        $this->report(
            $this->claim($recipient, $this->foodPost($donor, ['judul' => 'Kasus Tidak Terbukti'])),
            [
                'status_penanganan' => ReportStatus::SELESAI,
                'tindak_lanjut' => ReportStatus::dismissNote('Tidak ada pelanggaran.'),
            ],
        );

        $this->actingAs($admin)
            ->get(route('admin.reports.show', $report))
            ->assertOk()
            ->assertSee('Tinjau Laporan Makanan')
            ->assertSee('Makanan berbau tidak sedap.')
            ->assertSee('Nasi Bukti')
            ->assertSee('Dapur Bukti')
            ->assertSee($donorUser->email)
            ->assertSee('Panti Bukti')
            ->assertSee($recipientUser->nama)
            ->assertViewHas('provenReportCount', 1)
            ->assertDontSee('ZXY789')
            ->assertDontSee('Tandai Selesai');
    }

    public function test_process_then_resolve_saves_follow_up_and_notifies_reporter(): void
    {
        $admin = $this->activeUser(Role::Administrator);
        [$donor] = $this->donorProfile();
        [$recipient, $recipientUser] = $this->recipientProfile();
        $report = $this->report($this->claim($recipient, $this->foodPost($donor)));

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), ['aksi' => 'proses'])
            ->assertRedirect(route('admin.reports.show', $report))
            ->assertSessionHas('status', 'Laporan ditandai sedang diproses.');

        $this->assertSame(ReportStatus::DIPROSES, $report->fresh()->status_penanganan);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $recipientUser->id,
            'judul' => 'Laporan Sedang Diproses',
            'tipe' => NotificationType::Report->value,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), [
                'aksi' => 'selesaikan',
                'tindak_lanjut' => 'Donatur dihubungi dan diminta memperbaiki kualitas makanan.',
            ])
            ->assertRedirect(route('admin.reports.index'))
            ->assertSessionHas('status', 'Laporan berhasil diselesaikan.');

        $report->refresh();

        $this->assertSame(ReportStatus::SELESAI, $report->status_penanganan);
        $this->assertSame(
            'Donatur dihubungi dan diminta memperbaiki kualitas makanan.',
            $report->tindak_lanjut,
        );
        $this->assertSame(AccountStatus::Aktif, $donor->user->fresh()->status_akun);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $recipientUser->id,
            'judul' => 'Laporan Selesai Ditangani',
            'tipe' => NotificationType::Report->value,
        ]);
    }

    public function test_resolving_with_block_option_blocks_the_donor_and_clears_sessions(): void
    {
        $admin = $this->activeUser(Role::Administrator);
        [$donor, $donorUser] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();
        $report = $this->report($this->claim($recipient, $this->foodPost($donor)));

        DB::table('sessions')->insert([
            'id' => 'report-session-'.$donorUser->id,
            'user_id' => $donorUser->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), [
                'aksi' => 'selesaikan',
                'tindak_lanjut' => 'Pelanggaran terbukti berulang, akun donor diblokir.',
                'blokir_donor' => '1',
            ])
            ->assertRedirect(route('admin.reports.index'))
            ->assertSessionHas('status', 'Laporan berhasil diselesaikan dan akun donor diblokir.');

        $this->assertSame(ReportStatus::SELESAI, $report->fresh()->status_penanganan);
        $this->assertSame(AccountStatus::Diblokir, $donorUser->fresh()->status_akun);
        $this->assertDatabaseMissing('sessions', ['id' => 'report-session-'.$donorUser->id]);

        $notification = InAppNotification::query()
            ->where('user_id', $donorUser->id)
            ->where('judul', 'Akun Anda Diblokir')
            ->sole();

        $this->assertSame(NotificationType::Account->value, $notification->tipe);
        $this->assertStringContainsString('Pelanggaran terbukti berulang', $notification->pesan);
    }

    public function test_resolving_already_blocked_donor_still_finishes_the_report(): void
    {
        $admin = $this->activeUser(Role::Administrator);
        [$donor, $donorUser] = $this->donorProfile();
        $donorUser->update(['status_akun' => AccountStatus::Diblokir]);
        [$recipient] = $this->recipientProfile();
        $report = $this->report($this->claim($recipient, $this->foodPost($donor)));

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), [
                'aksi' => 'selesaikan',
                'tindak_lanjut' => 'Laporan tetap ditutup meski donor sudah diblokir.',
                'blokir_donor' => '1',
            ])
            ->assertRedirect(route('admin.reports.index'))
            ->assertSessionHas('status', 'Laporan berhasil diselesaikan. Akun donor sudah diblokir sebelumnya.');

        $this->assertSame(ReportStatus::SELESAI, $report->fresh()->status_penanganan);
    }

    public function test_dismissing_a_report_saves_the_not_proven_prefix(): void
    {
        $admin = $this->activeUser(Role::Administrator);
        [$donor, $donorUser] = $this->donorProfile();
        [$recipient, $recipientUser] = $this->recipientProfile();
        $report = $this->report($this->claim($recipient, $this->foodPost($donor)));

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), [
                'aksi' => 'tutup',
                'tindak_lanjut' => 'Pemeriksaan ulang tidak menemukan pelanggaran.',
                'blokir_donor' => '1',
            ])
            ->assertRedirect(route('admin.reports.index'))
            ->assertSessionHas('status', 'Laporan ditutup sebagai tidak terbukti.');

        $report->refresh();

        $this->assertSame(ReportStatus::SELESAI, $report->status_penanganan);
        $this->assertSame(
            ReportStatus::DISMISS_PREFIX.'Pemeriksaan ulang tidak menemukan pelanggaran.',
            $report->tindak_lanjut,
        );
        $this->assertTrue(ReportStatus::isDismissed($report->tindak_lanjut));
        $this->assertSame(AccountStatus::Aktif, $donorUser->fresh()->status_akun);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $recipientUser->id,
            'judul' => 'Laporan Selesai Ditangani',
            'tipe' => NotificationType::Report->value,
        ]);
    }

    public function test_validation_rejects_missing_or_too_long_follow_up(): void
    {
        $admin = $this->activeUser(Role::Administrator);
        [$donor] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();
        $report = $this->report($this->claim($recipient, $this->foodPost($donor)));

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), ['aksi' => 'selesaikan'])
            ->assertSessionHasErrors('tindak_lanjut');

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), [
                'aksi' => 'selesaikan',
                'tindak_lanjut' => Str::repeat('a', 256),
            ])
            ->assertSessionHasErrors('tindak_lanjut');

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), [
                'aksi' => 'tutup',
                'tindak_lanjut' => Str::repeat('a', 236),
            ])
            ->assertSessionHasErrors('tindak_lanjut');

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), ['aksi' => 'tidak-valid'])
            ->assertSessionHasErrors('aksi');

        $this->assertSame(ReportStatus::MENUNGGU, $report->fresh()->status_penanganan);
    }

    public function test_finished_reports_cannot_be_changed_again(): void
    {
        $admin = $this->activeUser(Role::Administrator);
        [$donor] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();
        $report = $this->report($this->claim($recipient, $this->foodPost($donor)), [
            'status_penanganan' => ReportStatus::SELESAI,
            'tindak_lanjut' => 'Sudah selesai ditangani.',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), ['aksi' => 'proses'])
            ->assertSessionHas('error', 'Laporan yang sudah selesai tidak dapat diubah.');

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), [
                'aksi' => 'selesaikan',
                'tindak_lanjut' => 'Percobaan mengubah laporan selesai.',
            ])
            ->assertSessionHas('error', 'Laporan yang sudah selesai tidak dapat diubah.');

        $report->refresh();

        $this->assertSame(ReportStatus::SELESAI, $report->status_penanganan);
        $this->assertSame('Sudah selesai ditangani.', $report->tindak_lanjut);
    }

    private function activeUser(Role $role, ?string $name = null): User
    {
        return User::factory()->create([
            'nama' => $name ?? $role->value.' '.Str::random(8),
            'email' => Str::lower($role->value).'-'.Str::random(12).'@example.com',
            'role' => $role,
            'status_akun' => AccountStatus::Aktif,
        ]);
    }

    /**
     * @return array{0: DonorProfile, 1: User}
     */
    private function donorProfile(array $overrides = []): array
    {
        $user = $this->activeUser(Role::Donor);

        $donor = $user->donorProfile()->create($overrides + [
            'nama_usaha' => 'Donor '.Str::random(8),
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor No. 1',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);

        return [$donor, $user];
    }

    /**
     * @return array{0: RecipientProfile, 1: User}
     */
    private function recipientProfile(array $overrides = []): array
    {
        $user = $this->activeUser(Role::Penerima);

        $recipient = $user->recipientProfile()->create($overrides + [
            'nama_lembaga' => 'Panti '.Str::random(8),
            'jenis_lembaga' => 'Yayasan',
            'alamat' => 'Jl. Penerima No. 1',
            'lat' => -6.2,
            'lng' => 106.8,
        ]);

        return [$recipient, $user];
    }

    private function foodPost(DonorProfile $donor, array $overrides = []): FoodPost
    {
        $category = FoodCategory::query()->firstOrCreate(['nama_kategori' => 'Karbohidrat']);

        return FoodPost::create($overrides + [
            'judul' => 'Makanan '.Str::random(8),
            'deskripsi' => 'Deskripsi makanan uji',
            'foto' => 'seed/placeholder.webp',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => 'Jl. Makanan No. 1',
            'lat' => -6.2,
            'lng' => 106.8,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donor->id,
            'category_id' => $category->id,
        ]);
    }

    private function claim(RecipientProfile $recipient, FoodPost $post, array $overrides = []): Claim
    {
        return Claim::create($overrides + [
            'post_id' => $post->id,
            'recipient_id' => $recipient->id,
            'jumlah_porsi' => 1,
            'status' => 'completed',
            'metode_pengambilan' => Claim::METHOD_AMBIL_SENDIRI,
            'kode_verifikasi' => Str::upper(Str::random(6)),
            'tanggal_klaim' => today(),
            'approved_at' => now()->subDay(),
            'completed_at' => now(),
        ]);
    }

    private function report(Claim $claim, array $overrides = []): FoodReview
    {
        return FoodReview::create($overrides + [
            'claim_id' => $claim->id,
            'rating' => null,
            'komentar' => 'Laporan makanan tidak layak.',
            'jenis_feedback' => ClaimFeedbackService::JENIS_LAPORAN,
            'foto_bukti' => null,
            'status_penanganan' => ReportStatus::MENUNGGU,
            'tindak_lanjut' => null,
        ]);
    }
}
