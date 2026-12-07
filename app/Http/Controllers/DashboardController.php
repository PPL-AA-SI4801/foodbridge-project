<?php

namespace App\Http\Controllers;

use App\Models\Claim;
use App\Models\FoodPost;
use App\Support\ClaimStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Show the donor impact and operational dashboard.
     */
    public function donor(Request $request): View|RedirectResponse
    {
        $validator = Validator::make(
            $request->only(['start_datetime', 'end_datetime']),
            [
                'start_datetime' => ['nullable', 'date'],
                'end_datetime' => ['nullable', 'date'],
            ],
            [
                'start_datetime.date' => 'Format tanggal dan waktu mulai tidak valid.',
                'end_datetime.date' => 'Format tanggal dan waktu selesai tidak valid.',
            ]
        );

        $validator->after(function ($validator) use ($request): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $rawStart = $request->query('start_datetime');
            $rawEnd = $request->query('end_datetime');

            if (is_string($rawStart) && $rawStart !== '' && is_string($rawEnd) && $rawEnd !== '') {
                $start = Carbon::parse($rawStart);
                $end = Carbon::parse($rawEnd);

                if ($end->lt($start)) {
                    $validator->errors()->add(
                        'end_datetime',
                        'Tanggal dan waktu selesai harus setelah atau sama dengan tanggal dan waktu mulai.'
                    );
                }
            }
        });

        if ($validator->fails()) {
            return redirect()
                ->route('dashboard.donor')
                ->withErrors($validator)
                ->withInput();
        }

        $rawStart = $request->query('start_datetime');
        $rawEnd = $request->query('end_datetime');

        $startAt = is_string($rawStart) && trim($rawStart) !== ''
            ? Carbon::parse($rawStart)
            : null;
        $endAt = is_string($rawEnd) && trim($rawEnd) !== ''
            ? Carbon::parse($rawEnd)
            : null;

        $startDatetimeInput = $startAt?->format('Y-m-d\TH:i') ?? '';
        $endDatetimeInput = $endAt?->format('Y-m-d\TH:i') ?? '';
        $hasDateFilter = $startAt !== null || $endAt !== null;

        $donorProfile = $request->user()?->donorProfile;
        $completedStatuses = ClaimStatus::GROUPS['selesai'];
        $pendingStatuses = ClaimStatus::GROUPS['menunggu'];
        $approvedStatuses = ClaimStatus::GROUPS['disetujui'];

        if ($donorProfile === null) {
            return view('donor.dashboard', [
                'donorProfile' => null,
                'totalPortionsDistributed' => 0,
                'completedClaimsCount' => 0,
                'helpedRecipientsCount' => 0,
                'estimatedBeneficiaries' => 0,
                'availablePostsCount' => 0,
                'totalPostsCount' => 0,
                'pendingClaimsCount' => 0,
                'approvedClaimsCount' => 0,
                'trendChartData' => collect(),
                'categoryChartData' => collect(),
                'recentCompletedClaims' => collect(),
                'startDatetimeInput' => $startDatetimeInput,
                'endDatetimeInput' => $endDatetimeInput,
                'startAt' => $startAt,
                'endAt' => $endAt,
                'hasDateFilter' => $hasDateFilter,
            ]);
        }

        $completedClaimsQuery = Claim::query()
            ->whereIn('status', $completedStatuses)
            ->whereHas('post', fn (Builder $query) => $query->where('donor_id', $donorProfile->id))
            ->when($startAt !== null, function (Builder $query) use ($startAt): void {
                $query->where(function (Builder $sub) use ($startAt): void {
                    $sub->where('completed_at', '>=', $startAt)
                        ->orWhere(function (Builder $fallback) use ($startAt): void {
                            $fallback->whereNull('completed_at')
                                ->whereDate('tanggal_klaim', '>=', $startAt->toDateString());
                        });
                });
            })
            ->when($endAt !== null, function (Builder $query) use ($endAt): void {
                $query->where(function (Builder $sub) use ($endAt): void {
                    $sub->where('completed_at', '<=', $endAt)
                        ->orWhere(function (Builder $fallback) use ($endAt): void {
                            $fallback->whereNull('completed_at')
                                ->whereDate('tanggal_klaim', '<=', $endAt->toDateString());
                        });
                });
            });

        $completedClaims = (clone $completedClaimsQuery)
            ->with(['post.category', 'recipient'])
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->get();

        $totalPortionsDistributed = (int) $completedClaims->sum('jumlah_porsi');
        $completedClaimsCount = $completedClaims->count();
        $helpedRecipientsCount = $completedClaims->pluck('recipient_id')->filter()->unique()->count();
        $estimatedBeneficiaries = $totalPortionsDistributed;

        $availablePostsCount = FoodPost::query()
            ->where('donor_id', $donorProfile->id)
            ->available()
            ->count();

        $totalPostsCount = FoodPost::query()
            ->where('donor_id', $donorProfile->id)
            ->count();

        $pendingClaimsCount = Claim::query()
            ->whereIn('status', $pendingStatuses)
            ->whereHas('post', fn (Builder $query) => $query->where('donor_id', $donorProfile->id))
            ->count();

        $approvedClaimsCount = Claim::query()
            ->whereIn('status', $approvedStatuses)
            ->whereHas('post', fn (Builder $query) => $query->where('donor_id', $donorProfile->id))
            ->count();

        // Build daily distribution trend chart data for this Donor (sorted chronologically).
        $groupedByDate = $completedClaims
            ->groupBy(function (Claim $claim): string {
                $timestamp = $claim->completed_at ?? $claim->tanggal_klaim;

                return $timestamp ? Carbon::parse($timestamp)->format('Y-m-d') : 'Tanpa Tanggal';
            })
            ->sortKeys();

        $maxTrendPortions = max(1, (int) $groupedByDate->map(fn ($items) => $items->sum('jumlah_porsi'))->max());

        $trendChartData = $groupedByDate
            ->map(function ($items, string $dateKey) use ($maxTrendPortions): array {
                $portions = (int) $items->sum('jumlah_porsi');
                $claims = $items->count();
                $label = $dateKey !== 'Tanpa Tanggal'
                    ? Carbon::parse($dateKey)->format('d M Y')
                    : $dateKey;

                return [
                    'date_key' => $dateKey,
                    'label' => $label,
                    'portions' => $portions,
                    'claims' => $claims,
                    'percentage' => (int) round(($portions / $maxTrendPortions) * 100),
                ];
            })
            ->values();

        // Build nutrition category distribution chart data for this Donor.
        $groupedByCategory = $completedClaims
            ->groupBy(fn (Claim $claim): string => $claim->post?->category?->nama_kategori ?? 'Tanpa Kategori');

        $categoryChartData = $groupedByCategory
            ->map(function ($items, string $categoryName) use ($totalPortionsDistributed): array {
                $portions = (int) $items->sum('jumlah_porsi');
                $claims = $items->count();
                $percentage = $totalPortionsDistributed > 0
                    ? (int) round(($portions / $totalPortionsDistributed) * 100)
                    : 0;

                return [
                    'category' => $categoryName,
                    'portions' => $portions,
                    'claims' => $claims,
                    'percentage' => $percentage,
                ];
            })
            ->sortByDesc('portions')
            ->values();

        $recentCompletedClaims = $completedClaims->take(8)->values();

        return view('donor.dashboard', [
            'donorProfile' => $donorProfile,
            'totalPortionsDistributed' => $totalPortionsDistributed,
            'completedClaimsCount' => $completedClaimsCount,
            'helpedRecipientsCount' => $helpedRecipientsCount,
            'estimatedBeneficiaries' => $estimatedBeneficiaries,
            'availablePostsCount' => $availablePostsCount,
            'totalPostsCount' => $totalPostsCount,
            'pendingClaimsCount' => $pendingClaimsCount,
            'approvedClaimsCount' => $approvedClaimsCount,
            'trendChartData' => $trendChartData,
            'categoryChartData' => $categoryChartData,
            'recentCompletedClaims' => $recentCompletedClaims,
            'startDatetimeInput' => $startDatetimeInput,
            'endDatetimeInput' => $endDatetimeInput,
            'startAt' => $startAt,
            'endAt' => $endAt,
            'hasDateFilter' => $hasDateFilter,
        ]);
    }

    /**
     * Show the recipient dashboard.
     */
    public function recipient(): View
    {
        return view('dashboard');
    }
}

