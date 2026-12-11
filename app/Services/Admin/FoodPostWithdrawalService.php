<?php

namespace App\Services\Admin;

use App\Enums\FoodPostStatus;
use App\Enums\NotificationType;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\FoodPost;
use App\Models\InAppNotification;
use App\Models\User;
use App\Support\ClaimStatus;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Business rules for administrator food post withdrawal (PBI-25).
 *
 * Ensures status transition, pending claim rejection, and donor/recipient
 * notifications run atomically within a single database transaction.
 */
class FoodPostWithdrawalService
{
    /**
     * Withdraw an available food post with a reason, rejecting pending claims
     * and notifying the donor and affected recipients.
     *
     * @throws AuthorizationException when the actor is not an administrator.
     * @throws DomainException when the reason is invalid or the post is not eligible for withdrawal.
     */
    public function withdraw(FoodPost $foodPost, User $administrator, string $reason): FoodPost
    {
        if (! $administrator->hasRole(Role::Administrator)) {
            throw new AuthorizationException('Hanya Administrator yang dapat menarik postingan makanan.');
        }

        $cleanReason = trim($reason);

        if ($cleanReason === '') {
            throw new DomainException('Alasan penarikan wajib diisi.');
        }

        if (mb_strlen($cleanReason) > 255) {
            throw new DomainException('Alasan penarikan maksimal 255 karakter.');
        }

        return DB::transaction(function () use ($foodPost, $administrator, $cleanReason): FoodPost {
            /** @var FoodPost $lockedPost */
            $lockedPost = FoodPost::query()
                ->with('donor')
                ->lockForUpdate()
                ->findOrFail($foodPost->id);

            $this->ensurePostCanBeWithdrawn($lockedPost);

            $lockedPost->status = FoodPostStatus::Ditarik;
            $lockedPost->alasan_penarikan = $cleanReason;
            $lockedPost->ditarik_at = now();
            $lockedPost->ditarik_oleh = $administrator->id;
            $lockedPost->save();

            $pendingClaims = $lockedPost->claims()
                ->with('recipient')
                ->whereIn('status', ClaimStatus::GROUPS['menunggu'])
                ->lockForUpdate()
                ->get();

            foreach ($pendingClaims as $claim) {
                $claim->status = 'rejected';
                $claim->save();
            }

            $this->notifyDonor($lockedPost, $cleanReason);

            foreach ($pendingClaims as $claim) {
                $this->notifyRejectedRecipient($lockedPost, $claim, $cleanReason);
            }

            return $lockedPost->fresh(['donor.user', 'category', 'withdrawnBy']) ?? $lockedPost;
        });
    }

    /**
     * Summarize claims for a food post grouped by normalized status keys.
     *
     * @return array{menunggu: int, disetujui: int, selesai: int, ditolak: int, total: int}
     */
    public function claimSummary(FoodPost $foodPost): array
    {
        $summary = [
            'menunggu' => 0,
            'disetujui' => 0,
            'selesai' => 0,
            'ditolak' => 0,
            'total' => 0,
        ];

        $counts = $foodPost->claims()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        foreach ($counts as $status => $count) {
            $normalized = ClaimStatus::normalize($status);
            $intCount = (int) $count;

            if (array_key_exists($normalized, $summary)) {
                $summary[$normalized] += $intCount;
            }

            $summary['total'] += $intCount;
        }

        return $summary;
    }

    /**
     * Verify all domain guards before withdrawing a food post.
     *
     * @throws DomainException
     */
    private function ensurePostCanBeWithdrawn(FoodPost $foodPost): void
    {
        if ($foodPost->status === FoodPostStatus::Ditarik) {
            throw new DomainException('Postingan sudah ditarik sebelumnya.');
        }

        if ($foodPost->isExpired()) {
            throw new DomainException('Postingan yang sudah kedaluwarsa tidak dapat ditarik.');
        }

        if ($foodPost->hasApprovedClaims()) {
            throw new DomainException('Postingan tidak dapat ditarik karena sudah memiliki klaim yang disetujui.');
        }

        if ($foodPost->status !== FoodPostStatus::Tersedia) {
            throw new DomainException('Hanya postingan berstatus tersedia yang dapat ditarik.');
        }
    }

    /**
     * Send an in-app notification to the donor informing them of the withdrawal.
     */
    private function notifyDonor(FoodPost $foodPost, string $reason): void
    {
        $donorUserId = $foodPost->donor?->user_id;

        if (! $donorUserId) {
            return;
        }

        InAppNotification::create([
            'user_id' => $donorUserId,
            'judul' => 'Postingan Ditarik',
            'pesan' => sprintf(
                'Postingan makanan "%s" milik usaha Anda telah ditarik oleh Administrator. Alasan: %s',
                $foodPost->judul,
                $reason,
            ),
            'tipe' => NotificationType::FoodPost->value,
        ]);
    }

    /**
     * Send an in-app notification to a recipient whose pending claim was rejected.
     */
    private function notifyRejectedRecipient(FoodPost $foodPost, Claim $claim, string $reason): void
    {
        $recipientUserId = $claim->recipient?->user_id;

        if (! $recipientUserId) {
            return;
        }

        InAppNotification::create([
            'user_id' => $recipientUserId,
            'judul' => 'Klaim Ditolak',
            'pesan' => sprintf(
                'Klaim Anda untuk makanan "%s" ditolak karena postingan ditarik oleh Administrator. Alasan: %s',
                $foodPost->judul,
                $reason,
            ),
            'tipe' => NotificationType::Claim->value,
        ]);
    }
}
