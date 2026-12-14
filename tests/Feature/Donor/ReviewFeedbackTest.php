<?php

namespace Tests\Feature\Donor;

use App\Enums\FoodPostStatus;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\DonorProfile;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use App\Models\FoodReview;
use App\Models\RecipientProfile;
use App\Models\User;
use App\Services\ClaimFeedbackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class ReviewFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_tc24_01_donor_sees_review_given_by_recipient(): void
    {
        [$donor, $donorUser] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();
        $post = $this->foodPost($donor, ['judul' => 'Nasi Kotak Ulasan']);
        $review = $this->feedback($this->claim($recipient, $post), [
            'rating' => 5,
            'komentar' => 'Ulasan dari penerima.',
        ]);

        $this->actingAs($donorUser)
            ->get(route('donor.reviews.index'))
            ->assertOk()
            ->assertSee('Ulasan dan Laporan')
            ->assertSee('Nasi Kotak Ulasan')
            ->assertSee(route('donor.reviews.show', $review));
    }

    public function test_tc24_02_review_rating_comment_and_time_are_shown(): void
    {
        [$donor, $donorUser] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();
        $post = $this->foodPost($donor, ['judul' => 'Nasi Kotak Detail']);
        $review = $this->feedback($this->claim($recipient, $post), [
            'rating' => 4,
            'komentar' => 'Makanan enak dan rapi.',
            'created_at' => now()->setDate(2026, 12, 7)->setTime(10, 30),
        ]);

        $this->actingAs($donorUser)
            ->get(route('donor.reviews.show', $review))
            ->assertOk()
            ->assertSee('4/5')
            ->assertSee('Makanan enak dan rapi.')
            ->assertSee('07 Desember 2026, 10:30');
    }

    public function test_tc24_03_donor_sees_unfit_food_report(): void
    {
        [$donor, $donorUser] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();
        $post = $this->foodPost($donor, ['judul' => 'Nasi Kotak Laporan']);
        $report = $this->feedback($this->claim($recipient, $post), [
            'jenis_feedback' => ClaimFeedbackService::JENIS_LAPORAN,
            'komentar' => 'Makanan basi saat diterima.',
            'status_penanganan' => 'menunggu',
        ]);

        $this->actingAs($donorUser)
            ->get(route('donor.reviews.index'))
            ->assertOk()
            ->assertSee('Nasi Kotak Laporan')
            ->assertSee('Laporan')
            ->assertSee(route('donor.reviews.show', $report));
    }

    public function test_tc24_04_report_description_and_handling_status_are_shown(): void
    {
        [$donor, $donorUser] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();
        $post = $this->foodPost($donor, ['judul' => 'Nasi Kotak Status']);
        $report = $this->feedback($this->claim($recipient, $post), [
            'jenis_feedback' => ClaimFeedbackService::JENIS_LAPORAN,
            'komentar' => 'Makanan berbau asam saat diterima.',
            'status_penanganan' => 'menunggu',
        ]);

        $this->actingAs($donorUser)
            ->get(route('donor.reviews.show', $report))
            ->assertOk()
            ->assertSee('Deskripsi laporan')
            ->assertSee('Makanan berbau asam saat diterima.')
            ->assertSee('Status penanganan')
            ->assertSee('Menunggu Penanganan');
    }

    public function test_tc24_05_reviews_and_reports_are_scoped_to_logged_in_donor_posts(): void
    {
        [$donorA, $donorAUser] = $this->donorProfile();
        [$donorB] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();
        $postA = $this->foodPost($donorA, ['judul' => 'Makanan Donor A']);
        $postB = $this->foodPost($donorB, ['judul' => 'Makanan Donor B']);
        $reviewA = $this->feedback($this->claim($recipient, $postA), ['komentar' => 'Feedback milik donor A.']);
        $reviewB = $this->feedback($this->claim($recipient, $postB), ['komentar' => 'Feedback milik donor B.']);

        $this->actingAs($donorAUser)
            ->get(route('donor.reviews.index'))
            ->assertOk()
            ->assertSee('Makanan Donor A')
            ->assertSee(route('donor.reviews.show', $reviewA))
            ->assertDontSee('Makanan Donor B')
            ->assertDontSee(route('donor.reviews.show', $reviewB));

        $this->actingAs($donorAUser)
            ->get(route('donor.reviews.show', $reviewB))
            ->assertNotFound();
    }

    public function test_tc24_06_page_shows_message_when_there_is_no_feedback(): void
    {
        [, $donorUser] = $this->donorProfile();

        $this->actingAs($donorUser)
            ->get(route('donor.reviews.index'))
            ->assertOk()
            ->assertSee('Belum ada ulasan atau laporan yang masuk.');
    }

    public function test_tc24_08_donor_cannot_change_or_delete_recipient_report(): void
    {
        [$donor, $donorUser] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();
        $post = $this->foodPost($donor);
        $report = $this->feedback($this->claim($recipient, $post), [
            'jenis_feedback' => ClaimFeedbackService::JENIS_LAPORAN,
            'komentar' => 'Laporan tidak boleh diubah donor.',
            'status_penanganan' => 'menunggu',
        ]);

        $response = $this->actingAs($donorUser)->get(route('donor.reviews.show', $report));

        $response->assertOk()
            ->assertSee('Laporan tidak boleh diubah donor.')
            ->assertDontSee('Ubah')
            ->assertDontSee('Hapus')
            ->assertDontSee('Edit');
    }

    public function test_tc24_09_guest_is_redirected_to_login_when_opening_reviews_page(): void
    {
        $this->get(route('donor.reviews.index'))
            ->assertRedirect(route('login'));
    }

    public function test_tc24_10_donor_sees_report_status_followed_up_by_administrator(): void
    {
        [$donor, $donorUser] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();
        $post = $this->foodPost($donor);
        $report = $this->feedback($this->claim($recipient, $post), [
            'jenis_feedback' => ClaimFeedbackService::JENIS_LAPORAN,
            'komentar' => 'Laporan sudah ditindaklanjuti.',
            'status_penanganan' => 'selesai',
            'tindak_lanjut' => 'Donatur telah dihubungi dan laporan ditutup.',
        ]);

        $this->actingAs($donorUser)
            ->get(route('donor.reviews.show', $report))
            ->assertOk()
            ->assertSee('Selesai')
            ->assertSee('Tindak lanjut administrator')
            ->assertSee('Donatur telah dihubungi dan laporan ditutup.');
    }

    public function test_tc24_reviews_page_offers_donor_scoped_excel_export(): void
    {
        [$donor, $donorUser] = $this->donorProfile();
        [$otherDonor] = $this->donorProfile();
        [$recipient] = $this->recipientProfile();

        $post = $this->foodPost($donor, ['judul' => 'Nasi Kotak Ekspor Ulasan']);
        $this->feedback($this->claim($recipient, $post), [
            'komentar' => 'Ulasan untuk ekspor.',
        ]);

        $otherPost = $this->foodPost($otherDonor, ['judul' => 'Makanan Donor Lain Ekspor']);
        $this->feedback($this->claim($recipient, $otherPost), [
            'komentar' => 'Tidak boleh ikut ekspor.',
        ]);

        $this->actingAs($donorUser)
            ->get(route('donor.reviews.index'))
            ->assertOk()
            ->assertSee('Export Excel')
            ->assertSee(route('donor.export'), false);

        $response = $this->actingAs($donorUser)->get(route('donor.export'));

        $response->assertOk()
            ->assertDownload('laporan-dampak-donor.xlsx');

        Storage::fake('local');
        Storage::disk('local')->put('review-page-export.xlsx', $response->streamedContent());

        $rows = IOFactory::load(Storage::disk('local')->path('review-page-export.xlsx'))
            ->getSheet(1)
            ->toArray();
        $titles = array_column(array_slice($rows, 1), 3);

        $this->assertContains('Nasi Kotak Ekspor Ulasan', $titles);
        $this->assertNotContains('Makanan Donor Lain Ekspor', $titles);
    }

    /**
     * @return array{0: DonorProfile, 1: User}
     */
    private function donorProfile(array $overrides = []): array
    {
        $user = User::factory()->create([
            'role' => Role::Donor,
            'status_akun' => 'aktif',
        ]);

        $donor = $user->donorProfile()->create(array_merge([
            'nama_usaha' => 'Donor '.Str::random(8),
            'jenis_usaha' => 'Restoran',
            'alamat' => 'Jl. Donor No. 1, Bandung',
            'lat' => -6.2,
            'lng' => 106.8,
        ], $overrides));

        return [$donor, $user];
    }

    /**
     * @return array{0: RecipientProfile, 1: User}
     */
    private function recipientProfile(array $overrides = []): array
    {
        $user = User::factory()->create([
            'role' => Role::Penerima,
            'status_akun' => 'aktif',
        ]);

        $recipient = $user->recipientProfile()->create(array_merge([
            'nama_lembaga' => 'Panti '.Str::random(8),
            'jenis_lembaga' => 'Panti Asuhan',
            'alamat' => 'Jl. Penerima No. 1, Bandung',
            'lat' => -6.9,
            'lng' => 107.6,
        ], $overrides));

        return [$recipient, $user];
    }

    private function foodPost(DonorProfile $donor, array $overrides = []): FoodPost
    {
        $category = FoodCategory::create(['nama_kategori' => 'Kategori '.Str::random(8)]);

        return FoodPost::create(array_merge([
            'judul' => 'Makanan '.Str::random(8),
            'deskripsi' => 'Deskripsi makanan untuk pengujian feedback.',
            'foto' => 'seed/placeholder.webp',
            'jumlah_porsi' => 10,
            'sisa_porsi' => 10,
            'alamat' => $donor->alamat,
            'lat' => $donor->lat,
            'lng' => $donor->lng,
            'batas_konsumsi' => now()->addDay(),
            'status' => FoodPostStatus::Tersedia,
            'donor_id' => $donor->id,
            'category_id' => $category->id,
        ], $overrides));
    }

    private function claim(RecipientProfile $recipient, FoodPost $post, array $overrides = []): Claim
    {
        return Claim::create(array_merge([
            'jumlah_porsi' => 1,
            'status' => 'completed',
            'metode_pengambilan' => Claim::METHOD_AMBIL_SENDIRI,
            'kode_verifikasi' => Str::upper(Str::random(6)),
            'tanggal_klaim' => today(),
            'approved_at' => now()->subDay(),
            'completed_at' => now(),
            'post_id' => $post->id,
            'recipient_id' => $recipient->id,
        ], $overrides));
    }

    private function feedback(Claim $claim, array $overrides = []): FoodReview
    {
        $jenis = $overrides['jenis_feedback'] ?? ClaimFeedbackService::JENIS_ULASAN;
        $createdAt = $overrides['created_at'] ?? null;
        unset($overrides['created_at']);

        $review = FoodReview::create(array_merge([
            'claim_id' => $claim->id,
            'rating' => $jenis === ClaimFeedbackService::JENIS_LAPORAN ? null : 5,
            'komentar' => 'Feedback pengujian.',
            'jenis_feedback' => $jenis,
            'foto_bukti' => null,
            'status_penanganan' => $jenis === ClaimFeedbackService::JENIS_LAPORAN ? 'menunggu' : null,
            'tindak_lanjut' => null,
        ], $overrides));

        if ($createdAt !== null) {
            $review->created_at = $createdAt;
            $review->save();
        }

        return $review->fresh();
    }
}
