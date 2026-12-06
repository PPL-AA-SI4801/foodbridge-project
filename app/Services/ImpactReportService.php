<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\DonorProfile;
use App\Models\User;
use App\Support\ClaimStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ImpactReportService
{
    public const EMPTY_REPORT_MESSAGE = 'Tidak ada data penyaluran untuk diekspor.';

    /**
     * Query klaim selesai milik satu donor dengan filter periode opsional.
     */
    public function donorCompletedClaimsQuery(
        DonorProfile $donor,
        ?Carbon $startAt = null,
        ?Carbon $endAt = null,
    ): Builder {
        $query = Claim::query()
            ->whereIn('claims.status', ClaimStatus::GROUPS['selesai'])
            ->whereHas('post', fn (Builder $query) => $query->where('donor_id', $donor->id));

        return $this->applyPeriod($query, $startAt, $endAt);
    }

    /**
     * Query seluruh klaim selesai platform dengan filter periode opsional.
     */
    public function platformCompletedClaimsQuery(
        ?Carbon $startAt = null,
        ?Carbon $endAt = null,
    ): Builder {
        $query = Claim::query()
            ->whereIn('claims.status', ClaimStatus::GROUPS['selesai']);

        return $this->applyPeriod($query, $startAt, $endAt);
    }

    /**
     * Ringkasan dampak dengan semantik yang sama seperti dashboard.
     *
     * @return array{
     *     total_portions_distributed: int,
     *     completed_claims_count: int,
     *     helped_recipients_count: int,
     *     estimated_beneficiaries: int
     * }
     */
    public function summary(Builder $query): array
    {
        $totalPortions = (int) (clone $query)->sum('claims.jumlah_porsi');

        return [
            'total_portions_distributed' => $totalPortions,
            'completed_claims_count' => (clone $query)->count(),
            'helped_recipients_count' => (clone $query)->distinct()->count('claims.recipient_id'),
            'estimated_beneficiaries' => $totalPortions,
        ];
    }

    /**
     * Jumlah akun donor dan penerima yang sedang aktif di platform.
     *
     * @return array{active_donors_count: int, active_recipients_count: int}
     */
    public function activeAccountCounts(): array
    {
        return [
            'active_donors_count' => User::query()
                ->where('role', Role::Donor->value)
                ->where('status_akun', AccountStatus::Aktif->value)
                ->count(),
            'active_recipients_count' => User::query()
                ->where('role', Role::Penerima->value)
                ->where('status_akun', AccountStatus::Aktif->value)
                ->count(),
        ];
    }

    /**
     * Distribusi porsi per kategori gizi, diurutkan dari porsi terbesar.
     *
     * @return list<array{category: string, portions: int, claims: int, percentage: int}>
     */
    public function categoryBreakdown(Builder $query, int $totalPortions): array
    {
        return (clone $query)
            ->join('food_posts', 'claims.post_id', '=', 'food_posts.id')
            ->leftJoin('food_categories', 'food_posts.category_id', '=', 'food_categories.id')
            ->selectRaw('food_categories.nama_kategori as category')
            ->selectRaw('SUM(claims.jumlah_porsi) as portions')
            ->selectRaw('COUNT(claims.id) as claims')
            ->groupBy('food_categories.nama_kategori')
            ->orderByDesc('portions')
            ->orderBy('category')
            ->get()
            ->map(function ($row) use ($totalPortions): array {
                $portions = (int) $row->portions;

                return [
                    'category' => $row->category ?? 'Tanpa Kategori',
                    'portions' => $portions,
                    'claims' => (int) $row->claims,
                    'percentage' => $totalPortions > 0
                        ? (int) round(($portions / $totalPortions) * 100)
                        : 0,
                ];
            })
            ->all();
    }

    /**
     * Terapkan filter periode yang sama dengan dashboard, termasuk fallback
     * tanggal klaim untuk data lama yang belum memiliki completed_at.
     */
    private function applyPeriod(Builder $query, ?Carbon $startAt, ?Carbon $endAt): Builder
    {
        return $query
            ->when($startAt !== null, function (Builder $query) use ($startAt): void {
                $query->where(function (Builder $sub) use ($startAt): void {
                    $sub->where('claims.completed_at', '>=', $startAt)
                        ->orWhere(function (Builder $fallback) use ($startAt): void {
                            $fallback->whereNull('claims.completed_at')
                                ->whereDate('claims.tanggal_klaim', '>=', $startAt->toDateString());
                        });
                });
            })
            ->when($endAt !== null, function (Builder $query) use ($endAt): void {
                $query->where(function (Builder $sub) use ($endAt): void {
                    $sub->where('claims.completed_at', '<=', $endAt)
                        ->orWhere(function (Builder $fallback) use ($endAt): void {
                            $fallback->whereNull('claims.completed_at')
                                ->whereDate('claims.tanggal_klaim', '<=', $endAt->toDateString());
                        });
                });
            });
    }
}
