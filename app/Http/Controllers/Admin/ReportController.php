<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HandleReportRequest;
use App\Models\FoodReview;
use App\Models\User;
use App\Services\Admin\ReportHandlingService;
use App\Support\ReportStatus;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(private readonly ReportHandlingService $reports) {}

    /**
     * Display incoming "laporan makanan tidak layak" with search and status filters.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(ReportStatus::FILTERS)],
        ]);

        $search = trim($validated['q'] ?? '');
        $activeStatus = $validated['status'] ?? null;

        return view('admin.reports.index', [
            'reports' => $this->reports->paginate([
                'q' => $search,
                'status' => $activeStatus,
            ]),
            'summary' => $this->reports->summary(),
            'search' => $search,
            'activeStatus' => $activeStatus,
            'pendingVerifications' => User::query()->pendingVerification()->count(),
        ]);
    }

    /**
     * Show one report for investigation, including donor history and reporter data.
     */
    public function show(FoodReview $report): View
    {
        $report = $this->reports->findReport($report);

        return view('admin.reports.show', [
            'report' => $report,
            'provenReportCount' => $this->reports->provenReportCount($report),
            'pendingVerifications' => User::query()->pendingVerification()->count(),
        ]);
    }

    /**
     * Process, finish, or close a report and optionally block the donor account.
     */
    public function update(HandleReportRequest $request, FoodReview $report): RedirectResponse
    {
        $report = $this->reports->findReport($report);
        $data = $request->validated();

        try {
            if ($data['aksi'] === 'proses') {
                $this->reports->markInProgress($report);

                return redirect()
                    ->route('admin.reports.show', $report)
                    ->with('status', 'Laporan ditandai sedang diproses.');
            }

            if ($data['aksi'] === 'tutup') {
                $this->reports->dismiss($report, $data['tindak_lanjut']);

                return redirect()
                    ->route('admin.reports.index')
                    ->with('status', 'Laporan ditutup sebagai tidak terbukti.');
            }

            $blockDonor = $request->boolean('blokir_donor');
            $donorUser = $report->claim?->post?->donor?->user;
            $donorWasBlocked = $donorUser?->status_akun === AccountStatus::Diblokir;
            $donorWasInactive = $donorUser !== null
                && ! $donorWasBlocked
                && $donorUser->status_akun !== AccountStatus::Aktif;

            $blockDonor
                ? $this->reports->resolveAndBlockDonor($report, $data['tindak_lanjut'])
                : $this->reports->resolve($report, $data['tindak_lanjut']);

            return redirect()
                ->route('admin.reports.index')
                ->with('status', $this->resolvedMessage($blockDonor, $donorUser, $donorWasBlocked, $donorWasInactive));
        } catch (DomainException $exception) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $exception->getMessage());
        }
    }

    private function resolvedMessage(
        bool $blockDonor,
        ?User $donorUser,
        bool $donorWasBlocked,
        bool $donorWasInactive,
    ): string {
        if (! $blockDonor) {
            return 'Laporan berhasil diselesaikan.';
        }

        if ($donorUser === null || ! $donorUser->hasRole(Role::Donor)) {
            return 'Laporan berhasil diselesaikan, tetapi akun donor tidak dapat diblokir.';
        }

        if ($donorWasBlocked) {
            return 'Laporan berhasil diselesaikan. Akun donor sudah diblokir sebelumnya.';
        }

        if ($donorWasInactive) {
            return 'Laporan berhasil diselesaikan. Akun donor tidak aktif sehingga tidak dapat diblokir.';
        }

        return 'Laporan berhasil diselesaikan dan akun donor diblokir.';
    }
}
