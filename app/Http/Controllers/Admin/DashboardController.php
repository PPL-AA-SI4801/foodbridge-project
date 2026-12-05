<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Exports\ImpactReportExport;
use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Models\FoodPost;
use App\Models\FoodRequest;
use App\Models\User;
use App\Services\ImpactReportService;
use App\Support\ClaimStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DashboardController extends Controller
{
    private const PLATFORM_EXPORT_FILENAME = 'laporan-dampak-platform.xlsx';

    /**
     * Show the administrator platform-wide impact and operational dashboard.
     */
    public function index(Request $request): View|RedirectResponse
    {
        FoodRequest::expireOverdue();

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
                ->route('dashboard.admin')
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

        $completedStatuses = ClaimStatus::GROUPS['selesai'];

        $completedClaimsQuery = Claim::query()
            ->whereIn('status', $completedStatuses)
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
            ->with(['post.category', 'post.donor', 'recipient'])
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->get();

        $totalPortionsDistributed = (int) $completedClaims->sum('jumlah_porsi');
        $completedClaimsCount = $completedClaims->count();
        $helpedRecipientsCount = $completedClaims->pluck('recipient_id')->filter()->unique()->count();
        $estimatedBeneficiaries = $totalPortionsDistributed;

        $activeDonorsCount = User::query()
            ->where('role', Role::Donor->value)
            ->where('status_akun', AccountStatus::Aktif->value)
            ->count();

        $activeRecipientsCount = User::query()
            ->where('role', Role::Penerima->value)
            ->where('status_akun', AccountStatus::Aktif->value)
            ->count();

        $accountRoles = [Role::Donor->value, Role::Penerima->value];

        $pendingVerifications = User::query()
            ->pendingVerification()
            ->count();

        $openRequestsCount = FoodRequest::query()
            ->openBoard()
            ->count();

        $activeFoodPostsCount = FoodPost::query()
            ->available()
            ->count();

        $totalFoodPostsCount = FoodPost::query()->count();

        $totalUsersCount = User::query()
            ->whereIn('role', $accountRoles)
            ->count();

        $blockedUsersCount = User::query()
            ->whereIn('role', $accountRoles)
            ->where('status_akun', AccountStatus::Diblokir->value)
            ->count();

        // Build daily distribution trend chart data (sorted chronologically).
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

        // Build nutrition category distribution chart data.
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

        return view('admin.dashboard', [
            'pendingVerifications' => $pendingVerifications,
            'openRequestsCount' => $openRequestsCount,
            'activeFoodPostsCount' => $activeFoodPostsCount,
            'totalFoodPostsCount' => $totalFoodPostsCount,
            'totalUsersCount' => $totalUsersCount,
            'blockedUsersCount' => $blockedUsersCount,
            'totalPortionsDistributed' => $totalPortionsDistributed,
            'completedClaimsCount' => $completedClaimsCount,
            'activeDonorsCount' => $activeDonorsCount,
            'activeRecipientsCount' => $activeRecipientsCount,
            'helpedRecipientsCount' => $helpedRecipientsCount,
            'estimatedBeneficiaries' => $estimatedBeneficiaries,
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
     * Unduh laporan dampak penyaluran seluruh platform dalam format Excel.
     */
    public function export(Request $request, ImpactReportService $reports): BinaryFileResponse|RedirectResponse
    {
        $period = $this->validatedReportPeriod($request, 'dashboard.admin');

        if ($period instanceof RedirectResponse) {
            return $period;
        }

        [$startAt, $endAt] = $period;

        $query = $reports->platformCompletedClaimsQuery($startAt, $endAt);

        if (! (clone $query)->exists()) {
            return $this->emptyReportRedirect($request, 'dashboard.admin');
        }

        $summary = [
            ...$reports->summary($query),
            ...$reports->activeAccountCounts(),
        ];

        $export = new ImpactReportExport(
            $query,
            $summary,
            $reports->categoryBreakdown($query, $summary['total_portions_distributed']),
            [
                'scope' => 'Seluruh platform FoodBridge',
                'period' => $this->periodLabel($startAt, $endAt),
                'generated_at' => now()->format('d/m/Y H:i'),
            ],
            true,
        );

        return Excel::download($export, self::PLATFORM_EXPORT_FILENAME);
    }

    /**
     * Validasi filter periode laporan dengan aturan yang sama seperti dashboard.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}|RedirectResponse
     */
    private function validatedReportPeriod(Request $request, string $redirectRoute): array|RedirectResponse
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
                ->route($redirectRoute)
                ->withErrors($validator)
                ->withInput();
        }

        $rawStart = $request->query('start_datetime');
        $rawEnd = $request->query('end_datetime');

        return [
            is_string($rawStart) && trim($rawStart) !== '' ? Carbon::parse($rawStart) : null,
            is_string($rawEnd) && trim($rawEnd) !== '' ? Carbon::parse($rawEnd) : null,
        ];
    }

    /**
     * Arahkan kembali ke dashboard dengan pesan saat tidak ada data untuk diekspor.
     */
    private function emptyReportRedirect(Request $request, string $routeName): RedirectResponse
    {
        return redirect()
            ->route($routeName, $this->filterQuery($request))
            ->with('error', ImpactReportService::EMPTY_REPORT_MESSAGE);
    }

    /**
     * @return array<string, string>
     */
    private function filterQuery(Request $request): array
    {
        return array_filter(
            $request->only(['start_datetime', 'end_datetime']),
            fn ($value): bool => is_string($value) && trim($value) !== ''
        );
    }

    private function periodLabel(?Carbon $startAt, ?Carbon $endAt): string
    {
        if ($startAt === null && $endAt === null) {
            return 'Seluruh periode';
        }

        if ($startAt !== null && $endAt !== null) {
            return $startAt->format('d/m/Y H:i').' s.d. '.$endAt->format('d/m/Y H:i');
        }

        if ($startAt !== null) {
            return 'Sejak '.$startAt->format('d/m/Y H:i');
        }

        return 'Sampai '.$endAt->format('d/m/Y H:i');
    }
}
