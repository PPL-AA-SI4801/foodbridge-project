<?php

namespace App\Services\Admin;

use App\Enums\NotificationType;
use App\Models\FoodReview;
use App\Models\InAppNotification;
use App\Services\ClaimFeedbackService;
use App\Support\ReportStatus;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Business rules for the administrator "Laporan Makanan Tidak Layak" screen.
 */
class ReportHandlingService
{
    /**
     * Number of reports shown on each page.
     */
    public const PER_PAGE = 10;

    public function __construct(private readonly UserManagementService $users) {}

    /**
     * Paginate reports only (regular reviews are excluded) with search and status filters.
     *
     * @param  array{q?: string|null, status?: string|null}  $filters
     */
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $search = trim((string) ($filters['q'] ?? ''));
        $status = $filters['status'] ?? null;
        $status = is_string($status) && in_array($status, ReportStatus::FILTERS, true) ? $status : null;

        return FoodReview::query()
            ->with(['claim.post.donor.user', 'claim.recipient.user'])
            ->where('jenis_feedback', ClaimFeedbackService::JENIS_LAPORAN)
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(function (Builder $subQuery) use ($term): void {
                    $subQuery->whereHas('claim.post', function (Builder $postQuery) use ($term): void {
                        $postQuery->where('judul', 'like', $term)
                            ->orWhereHas('donor', fn (Builder $donorQuery) => $donorQuery->where('nama_usaha', 'like', $term));
                    })->orWhereHas('claim.recipient', function (Builder $recipientQuery) use ($term): void {
                        $recipientQuery->where('nama_lembaga', 'like', $term);
                    });
                });
            })
            ->when($status !== null, fn (Builder $query) => $query->where('status_penanganan', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Count reports grouped by handling status, for the summary cards.
     *
     * @return array{menunggu: int, diproses: int, selesai: int, total: int}
     */
    public function summary(): array
    {
        $counts = FoodReview::query()
            ->where('jenis_feedback', ClaimFeedbackService::JENIS_LAPORAN)
            ->selectRaw('status_penanganan, COUNT(*) as total')
            ->groupBy('status_penanganan')
            ->pluck('total', 'status_penanganan');

        $menunggu = (int) ($counts[ReportStatus::MENUNGGU] ?? 0);
        $diproses = (int) ($counts[ReportStatus::DIPROSES] ?? 0);
        $selesai = (int) ($counts[ReportStatus::SELESAI] ?? 0);

        return [
            'menunggu' => $menunggu,
            'diproses' => $diproses,
            'selesai' => $selesai,
            'total' => $menunggu + $diproses + $selesai,
        ];
    }

    /**
     * Resolve a report by id, rejecting rows that are regular reviews with a 404.
     */
    public function findReport(FoodReview $report): FoodReview
    {
        return FoodReview::query()
            ->with(['claim.post.donor.user', 'claim.recipient.user'])
            ->where('jenis_feedback', ClaimFeedbackService::JENIS_LAPORAN)
            ->findOrFail($report->getKey());
    }

    /**
     * Move a new report to "diproses" and notify the reporting recipient.
     *
     * @throws DomainException when the report is already processed or finished.
     */
    public function markInProgress(FoodReview $report): FoodReview
    {
        return DB::transaction(function () use ($report): FoodReview {
            $locked = $this->lockReport($report);

            if ($locked->status_penanganan === ReportStatus::SELESAI) {
                throw new DomainException('Laporan yang sudah selesai tidak dapat diubah.');
            }

            if ($locked->status_penanganan !== ReportStatus::MENUNGGU) {
                throw new DomainException('Laporan ini sudah diproses.');
            }

            $locked->update(['status_penanganan' => ReportStatus::DIPROSES]);

            $this->notifyReporter(
                $locked,
                'Laporan Sedang Diproses',
                'Laporan Anda untuk makanan "'.$this->foodTitle($locked).'" sedang ditinjau oleh administrator.',
            );

            return $locked->refresh();
        });
    }

    /**
     * Finish a proven report with a follow-up note.
     *
     * @throws DomainException when the report is already finished.
     */
    public function resolve(FoodReview $report, string $tindakLanjut): FoodReview
    {
        return DB::transaction(function () use ($report, $tindakLanjut): FoodReview {
            $locked = $this->completeReport($report, $tindakLanjut);

            $this->notifyResolved($locked);

            return $locked->refresh();
        });
    }

    /**
     * Finish a proven report and block the donor account (UC-12 A2).
     *
     * @throws DomainException when the report is already finished.
     */
    public function resolveAndBlockDonor(FoodReview $report, string $tindakLanjut): FoodReview
    {
        return DB::transaction(function () use ($report, $tindakLanjut): FoodReview {
            $locked = $this->completeReport($report, $tindakLanjut);

            $donorUser = $locked->claim?->post?->donor?->user;

            if ($donorUser !== null) {
                $this->users->block($donorUser, $tindakLanjut);
            }

            $this->notifyResolved($locked);

            return $locked->refresh();
        });
    }

    /**
     * Close a report as not proven (A1) using the fixed "Tidak terbukti: " prefix.
     *
     * @throws DomainException when the report is already finished.
     */
    public function dismiss(FoodReview $report, string $catatan): FoodReview
    {
        return DB::transaction(function () use ($report, $catatan): FoodReview {
            $locked = $this->lockReport($report);

            $locked->update([
                'status_penanganan' => ReportStatus::SELESAI,
                'tindak_lanjut' => ReportStatus::dismissNote($catatan),
            ]);

            $locked->loadMissing(['claim.post', 'claim.recipient']);

            $this->notifyReporter(
                $locked,
                'Laporan Selesai Ditangani',
                'Laporan Anda untuk makanan "'.$this->foodTitle($locked).'" telah ditutup oleh administrator.',
            );

            return $locked->refresh();
        });
    }

    /**
     * Count this donor's earlier finished reports that were proven violations.
     */
    public function provenReportCount(FoodReview $report): int
    {
        $donorId = $report->claim?->post?->donor_id;

        if ($donorId === null) {
            return 0;
        }

        return FoodReview::query()
            ->where('jenis_feedback', ClaimFeedbackService::JENIS_LAPORAN)
            ->where('status_penanganan', ReportStatus::SELESAI)
            ->whereKeyNot($report->getKey())
            ->where(function (Builder $query): void {
                $query->whereNull('tindak_lanjut')
                    ->orWhere('tindak_lanjut', 'not like', ReportStatus::DISMISS_PREFIX.'%');
            })
            ->whereHas('claim.post', fn (Builder $query) => $query->where('donor_id', $donorId))
            ->count();
    }

    /**
     * Lock a report row and reject rows that are not reports or already finished.
     *
     * @throws DomainException when the report is already finished.
     */
    private function lockReport(FoodReview $report): FoodReview
    {
        $locked = FoodReview::query()
            ->where('jenis_feedback', ClaimFeedbackService::JENIS_LAPORAN)
            ->lockForUpdate()
            ->findOrFail($report->getKey());

        if ($locked->status_penanganan === ReportStatus::SELESAI) {
            throw new DomainException('Laporan yang sudah selesai tidak dapat diubah.');
        }

        return $locked;
    }

    /**
     * Lock an unfinished report, mark it finished, and save the follow-up note.
     *
     * @throws DomainException when the report is already finished.
     */
    private function completeReport(FoodReview $report, string $tindakLanjut): FoodReview
    {
        $locked = $this->lockReport($report);

        $locked->update([
            'status_penanganan' => ReportStatus::SELESAI,
            'tindak_lanjut' => trim($tindakLanjut),
        ]);

        $locked->loadMissing(['claim.post.donor.user', 'claim.recipient']);

        return $locked;
    }

    /**
     * Tell the reporting recipient that their report has been handled.
     */
    private function notifyResolved(FoodReview $report): void
    {
        $this->notifyReporter(
            $report,
            'Laporan Selesai Ditangani',
            'Laporan Anda untuk makanan "'.$this->foodTitle($report).'" telah selesai ditangani oleh administrator.',
        );
    }

    /**
     * Send an in-app notification to the recipient who filed the report.
     */
    private function notifyReporter(FoodReview $report, string $judul, string $pesan): void
    {
        $recipientUserId = $report->claim?->recipient?->user_id;

        if ($recipientUserId === null) {
            return;
        }

        InAppNotification::create([
            'user_id' => $recipientUserId,
            'judul' => $judul,
            'pesan' => $pesan,
            'tipe' => NotificationType::Report->value,
        ]);
    }

    private function foodTitle(FoodReview $report): string
    {
        return Str::limit($report->claim?->post?->judul ?? 'makanan', 80);
    }
}
