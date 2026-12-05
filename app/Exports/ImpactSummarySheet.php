<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class ImpactSummarySheet implements FromArray, ShouldAutoSize, WithTitle
{
    /**
     * Label indikator mengikuti urutan KPI dashboard.
     */
    private const SUMMARY_LABELS = [
        'total_portions_distributed' => 'Total Porsi Tersalurkan',
        'completed_claims_count' => 'Total Penyaluran Selesai',
        'helped_recipients_count' => 'Penerima Terbantu',
        'estimated_beneficiaries' => 'Estimasi Penerima Manfaat',
        'active_donors_count' => 'Donor Aktif',
        'active_recipients_count' => 'Penerima Aktif',
    ];

    /**
     * @param  array{scope: string, period: string, generated_at: string}  $meta
     * @param  array<string, int>  $summary
     * @param  list<array{category: string, portions: int, claims: int, percentage: int}>  $categoryBreakdown
     */
    public function __construct(
        private readonly array $meta,
        private readonly array $summary,
        private readonly array $categoryBreakdown,
    ) {}

    public function title(): string
    {
        return 'Ringkasan Dampak';
    }

    /**
     * @return list<list<int|string>>
     */
    public function array(): array
    {
        $rows = [
            ['Laporan Dampak Penyaluran Makanan FoodBridge'],
            ['Cakupan', $this->meta['scope']],
            ['Periode', $this->meta['period']],
            ['Dibuat', $this->meta['generated_at']],
            [],
            ['Indikator', 'Nilai'],
        ];

        foreach (self::SUMMARY_LABELS as $key => $label) {
            if (array_key_exists($key, $this->summary)) {
                $rows[] = [$label, $this->summary[$key]];
            }
        }

        $rows[] = [];
        $rows[] = ['Distribusi Porsi per Kategori Gizi'];
        $rows[] = ['Kategori Gizi', 'Porsi', 'Jumlah Klaim', 'Persentase'];

        if ($this->categoryBreakdown === []) {
            $rows[] = ['Belum ada data kategori gizi', 0, 0, '0%'];

            return $rows;
        }

        foreach ($this->categoryBreakdown as $category) {
            $rows[] = [
                $category['category'],
                $category['portions'],
                $category['claims'],
                $category['percentage'].'%',
            ];
        }

        return $rows;
    }
}
