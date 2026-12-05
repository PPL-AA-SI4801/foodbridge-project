<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ImpactReportExport implements Export, WithMultipleSheets
{
    /**
     * @param  array<string, int>  $summary
     * @param  list<array{category: string, portions: int, claims: int, percentage: int}>  $categoryBreakdown
     * @param  array{scope: string, period: string, generated_at: string}  $meta
     */
    public function __construct(
        private readonly Builder $detailQuery,
        private readonly array $summary,
        private readonly array $categoryBreakdown,
        private readonly array $meta,
        private readonly bool $includeDonor,
    ) {}

    /**
     * @return array<int, ImpactSummarySheet|ImpactDetailSheet>
     */
    public function sheets(): array
    {
        return [
            new ImpactSummarySheet($this->meta, $this->summary, $this->categoryBreakdown),
            $this->detailSheet(),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function summary(): array
    {
        return $this->summary;
    }

    /**
     * @return list<array{category: string, portions: int, claims: int, percentage: int}>
     */
    public function categoryBreakdown(): array
    {
        return $this->categoryBreakdown;
    }

    /**
     * @return array{scope: string, period: string, generated_at: string}
     */
    public function meta(): array
    {
        return $this->meta;
    }

    public function detailSheet(): ImpactDetailSheet
    {
        return new ImpactDetailSheet($this->detailQuery, $this->includeDonor);
    }
}
