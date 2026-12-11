<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FoodPostStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\WithdrawFoodPostRequest;
use App\Models\DonorProfile;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use App\Models\User;
use App\Services\Admin\FoodPostWithdrawalService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FoodPostController extends Controller
{
    /**
     * Display a listing of all food posts across every donor for the Administrator.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(array_column(FoodPostStatus::cases(), 'value'))],
            'category_id' => ['nullable', 'integer', 'exists:food_categories,id'],
            'donor_id' => ['nullable', 'integer', 'exists:donor_profiles,id'],
        ]);

        $search = trim($validated['q'] ?? '');
        $activeStatus = $validated['status'] ?? null;
        $selectedCategoryId = isset($validated['category_id']) ? (int) $validated['category_id'] : null;
        $selectedDonorId = isset($validated['donor_id']) ? (int) $validated['donor_id'] : null;

        $foodPosts = FoodPost::query()
            ->with(['category', 'donor'])
            ->withCount('claims')
            ->when($activeStatus !== null, fn ($query) => $query->where('status', $activeStatus))
            ->when($selectedCategoryId !== null, fn ($query) => $query->where('category_id', $selectedCategoryId))
            ->when($selectedDonorId !== null, fn ($query) => $query->where('donor_id', $selectedDonorId))
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';
                $query->where(function ($sub) use ($term): void {
                    $sub->where('judul', 'like', $term)
                        ->orWhere('deskripsi', 'like', $term)
                        ->orWhere('alamat', 'like', $term)
                        ->orWhereHas('donor', fn ($d) => $d->where('nama_usaha', 'like', $term));
                });
            })
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $statusCounts = FoodPost::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $categories = FoodCategory::query()
            ->orderBy('nama_kategori')
            ->get();

        $donors = DonorProfile::query()
            ->orderBy('nama_usaha')
            ->get();

        $pendingVerifications = User::query()
            ->pendingVerification()
            ->count();

        return view('admin.food-posts.index', compact(
            'foodPosts',
            'statusCounts',
            'categories',
            'donors',
            'search',
            'activeStatus',
            'selectedCategoryId',
            'selectedDonorId',
            'pendingVerifications',
        ));
    }

    /**
     * Display complete details and claim summary for a single food post (read-only).
     */
    public function show(FoodPost $foodPost, FoodPostWithdrawalService $withdrawalService): View
    {
        $foodPost->load(['category', 'donor.user', 'withdrawnBy']);

        $claimSummary = $withdrawalService->claimSummary($foodPost);
        $hasApprovedClaims = $claimSummary['disetujui'] > 0;
        $canBeWithdrawn = $foodPost->status === FoodPostStatus::Tersedia
            && ! $foodPost->isExpired()
            && ! $hasApprovedClaims;

        $pendingVerifications = User::query()
            ->pendingVerification()
            ->count();

        return view('admin.food-posts.show', compact(
            'foodPost',
            'claimSummary',
            'hasApprovedClaims',
            'canBeWithdrawn',
            'pendingVerifications',
        ));
    }

    /**
     * Withdraw a food post from the catalog with a reason provided by the Administrator.
     */
    public function withdraw(
        WithdrawFoodPostRequest $request,
        FoodPost $foodPost,
        FoodPostWithdrawalService $withdrawalService,
    ): RedirectResponse {
        try {
            $withdrawalService->withdraw(
                $foodPost,
                $request->user(),
                $request->validated('alasan_penarikan'),
            );
        } catch (DomainException $exception) {
            return redirect()
                ->route('admin.food-posts.show', $foodPost)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.food-posts.show', $foodPost)
            ->with('status', 'Postingan makanan berhasil ditarik dari katalog.');
    }
}
