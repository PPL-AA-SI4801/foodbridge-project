<?php

namespace App\Exports;

use App\Models\Claim;
use App\Support\ClaimStatus;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

class ImpactDetailSheet implements FromQuery, ShouldAutoSize, WithCustomChunkSize, WithHeadings, WithMapping, WithTitle
{
    public function __construct(
        private readonly Builder $detailQuery,
        private readonly bool $includeDonor,
    ) {}

    public function title(): string
    {
        return 'Detail Penyaluran';
    }

    public function query(): Builder
    {
        $relations = ['post.category', 'recipient'];

        if ($this->includeDonor) {
            $relations[] = 'post.donor';
        }

        return (clone $this->detailQuery)
            ->with($relations)
            ->orderByDesc('completed_at')
            ->orderByDesc('id');
    }

    public function chunkSize(): int
    {
        return 500;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        $headings = ['ID Klaim'];

        if ($this->includeDonor) {
            $headings[] = 'Donatur Penyalur';
        }

        return [
            ...$headings,
            'Lembaga Penerima',
            'Jenis Lembaga',
            'Makanan',
            'Kategori Gizi',
            'Porsi Tersalurkan',
            'Metode Pengambilan',
            'Tanggal Persetujuan',
            'Tanggal Penyelesaian',
            'Status Penyaluran',
        ];
    }

    /**
     * @return list<int|string>
     */
    public function map(mixed $row): array
    {
        /** @var Claim $row */
        $approvedAt = $row->approved_at?->format('d/m/Y H:i') ?? '-';

        $completedAt = $row->completed_at?->format('d/m/Y H:i')
            ?? $row->tanggal_klaim?->format('d/m/Y')
            ?? '-';

        $columns = [$row->id];

        if ($this->includeDonor) {
            $columns[] = $row->post?->donor?->nama_usaha ?? '-';
        }

        return [
            ...$columns,
            $row->recipient?->nama_lembaga ?? '-',
            $row->recipient?->jenis_lembaga ?? '-',
            $row->post?->judul ?? '-',
            $row->post?->category?->nama_kategori ?? 'Tanpa Kategori',
            (int) $row->jumlah_porsi,
            $this->pickupMethodLabel($row->metode_pengambilan),
            $approvedAt,
            $completedAt,
            $this->statusLabel($row->status),
        ];
    }

    private function statusLabel(?string $status): string
    {
        $key = ClaimStatus::normalize($status);

        return ClaimStatus::LABELS[$key] ?? ucfirst($key);
    }

    private function pickupMethodLabel(?string $method): string
    {
        return match ($method) {
            Claim::METHOD_AMBIL_SENDIRI => 'Ambil Sendiri',
            Claim::METHOD_KURIR_ONLINE, 'kurir' => 'Kurir Online',
            default => '-',
        };
    }
}
