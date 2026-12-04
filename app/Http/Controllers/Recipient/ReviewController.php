<?php

namespace App\Http\Controllers\Recipient;

use App\Http\Controllers\Controller;
use App\Http\Requests\Recipient\StoreLaporanRequest;
use App\Http\Requests\Recipient\StoreUlasanRequest;
use App\Models\Claim;
use App\Models\FoodReview;
use App\Services\ClaimFeedbackService;
use App\Support\ClaimStatus;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function __construct(
        private readonly ClaimFeedbackService $feedback,
    ) {}

    /**
     * Halaman Ulasan dan Laporan PBI-13: riwayat feedback + form untuk klaim selesai
     * yang belum memiliki feedback.
     */
    public function index(Request $request): View
    {
        $recipient = $request->user()->recipientProfile()->firstOrFail();

        $reviews = FoodReview::query()
            ->with(['claim.post'])
            ->whereHas('claim', fn ($query) => $query->where('recipient_id', $recipient->id))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10);

        $eligibleClaims = Claim::query()
            ->with(['post', 'foodReview'])
            ->where('recipient_id', $recipient->id)
            ->whereIn('status', ClaimStatus::GROUPS['selesai'])
            ->whereDoesntHave('foodReview')
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->get();

        $focusedClaimId = $request->integer('claim') ?: null;
        $focusedClaim = $focusedClaimId !== null
            ? $eligibleClaims->firstWhere('id', $focusedClaimId)
            : null;

        $jenis = $request->query('jenis') === ClaimFeedbackService::JENIS_LAPORAN
            ? ClaimFeedbackService::JENIS_LAPORAN
            : ClaimFeedbackService::JENIS_ULASAN;

        return view('recipient.reviews.index', [
            'reviews' => $reviews,
            'eligibleClaims' => $eligibleClaims,
            'focusedClaim' => $focusedClaim,
            'jenis' => $jenis,
        ]);
    }

    /**
     * Simpan ulasan kualitas untuk klaim selesai milik penerima.
     */
    public function storeUlasan(StoreUlasanRequest $request, Claim $claim)
    {
        try {
            $this->feedback->storeUlasan(
                $claim,
                $request->validated(),
                $request->file('foto_bukti'),
                $request->user()
            );
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('recipient.reviews.index')->with('success', 'Ulasan berhasil dikirim. Terima kasih atas penilaian Anda.');
    }

    /**
     * Simpan laporan makanan tidak layak untuk klaim selesai milik penerima.
     */
    public function storeLaporan(StoreLaporanRequest $request, Claim $claim)
    {
        try {
            $this->feedback->storeLaporan(
                $claim,
                $request->validated(),
                $request->file('foto_bukti'),
                $request->user()
            );
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('recipient.reviews.index')->with('success', 'Laporan berhasil dikirim dan diteruskan ke Administrator.');
    }
}
