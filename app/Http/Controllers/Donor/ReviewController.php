<?php

namespace App\Http\Controllers\Donor;

use App\Http\Controllers\Controller;
use App\Models\FoodReview;
use App\Services\ClaimFeedbackService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReviewController extends Controller
{
    /**
     * Display feedback received by the authenticated donor.
     */
    public function index(Request $request): View
    {
        $donor = $request->user()->donorProfile()->firstOrFail();

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'jenis' => ['nullable', Rule::in([ClaimFeedbackService::JENIS_ULASAN, ClaimFeedbackService::JENIS_LAPORAN])],
            'rating' => ['nullable', 'integer', 'between:1,5'],
        ]);

        $search = trim((string) ($validated['q'] ?? ''));
        $selectedJenis = $validated['jenis'] ?? null;
        $selectedRating = isset($validated['rating']) && $selectedJenis !== ClaimFeedbackService::JENIS_LAPORAN
            ? (int) $validated['rating']
            : null;

        $ownedByDonor = fn (Builder $query): Builder => $query->where('donor_id', $donor->id);

        $statistics = FoodReview::query()
            ->whereHas('claim.post', $ownedByDonor)
            ->selectRaw('COALESCE(SUM(CASE WHEN jenis_feedback = ? THEN 1 ELSE 0 END), 0) as total_ulasan', [ClaimFeedbackService::JENIS_ULASAN])
            ->selectRaw('AVG(CASE WHEN jenis_feedback = ? AND rating IS NOT NULL THEN rating END) as rata_rating', [ClaimFeedbackService::JENIS_ULASAN])
            ->selectRaw('COALESCE(SUM(CASE WHEN jenis_feedback = ? THEN 1 ELSE 0 END), 0) as total_laporan', [ClaimFeedbackService::JENIS_LAPORAN])
            ->selectRaw('COALESCE(SUM(CASE WHEN jenis_feedback = ? AND status_penanganan = ? THEN 1 ELSE 0 END), 0) as laporan_menunggu', [ClaimFeedbackService::JENIS_LAPORAN, 'menunggu'])
            ->first();

        $reviews = FoodReview::query()
            ->with(['claim.post', 'claim.recipient'])
            ->whereHas('claim.post', $ownedByDonor)
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('komentar', 'like', "%{$search}%")
                        ->orWhereHas('claim.post', fn (Builder $query) => $query->where('judul', 'like', "%{$search}%"))
                        ->orWhereHas('claim.recipient', fn (Builder $query) => $query->where('nama_lembaga', 'like', "%{$search}%"));
                });
            })
            ->when($selectedJenis !== null, fn (Builder $query) => $query->where('jenis_feedback', $selectedJenis))
            ->when($selectedRating !== null, function (Builder $query) use ($selectedRating): void {
                $query->where('jenis_feedback', ClaimFeedbackService::JENIS_ULASAN)
                    ->where('rating', $selectedRating);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('donor.reviews.index', [
            'reviews' => $reviews,
            'statistics' => $statistics,
            'search' => $search,
            'selectedJenis' => $selectedJenis,
            'selectedRating' => $selectedRating,
        ]);
    }

    /**
     * Display a read-only detail page for one feedback item owned by the donor.
     */
    public function show(Request $request, FoodReview $foodReview): View
    {
        $donor = $request->user()->donorProfile()->firstOrFail();

        $review = FoodReview::query()
            ->with(['claim.post.category', 'claim.recipient'])
            ->whereKey($foodReview->getKey())
            ->whereHas('claim.post', fn (Builder $query) => $query->where('donor_id', $donor->id))
            ->firstOrFail();

        return view('donor.reviews.show', compact('review'));
    }
}
