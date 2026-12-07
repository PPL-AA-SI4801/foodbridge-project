<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\NotificationType;
use App\Enums\Role;
use App\Models\Claim;
use App\Models\FoodReview;
use App\Models\InAppNotification;
use App\Models\User;
use App\Support\ClaimStatus;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ClaimFeedbackService
{
    public const JENIS_ULASAN = 'ulasan';

    public const JENIS_LAPORAN = 'laporan';

    /**
     * Simpan ulasan kualitas (rating 1-5 + komentar, foto opsional).
     *
     * @param  array{rating: int, komentar: string}  $data
     *
     * @throws DomainException
     */
    public function storeUlasan(Claim $claim, array $data, ?UploadedFile $foto, User $actor): FoodReview
    {
        $uploadedPath = null;

        try {
            return DB::transaction(function () use ($claim, $data, $foto, $actor, &$uploadedPath): FoodReview {
                $locked = $this->lockEligibleClaim($claim, $actor);

                if ($foto) {
                    $uploadedPath = $foto->store('review_proofs', 'public');
                }

                return FoodReview::create([
                    'claim_id' => $locked->id,
                    'rating' => (int) $data['rating'],
                    'komentar' => $data['komentar'],
                    'jenis_feedback' => self::JENIS_ULASAN,
                    'foto_bukti' => $uploadedPath,
                    'status_penanganan' => null,
                    'tindak_lanjut' => null,
                ]);
            });
        } catch (\Throwable $e) {
            $this->deleteOrphanedUpload($uploadedPath);

            throw $e;
        }
    }

    /**
     * Simpan laporan makanan tidak layak (deskripsi + foto wajib).
     * Laporan masuk antrean Administrator (status menunggu) dan memicu notifikasi.
     *
     * @param  array{komentar: string}  $data
     *
     * @throws DomainException
     */
    public function storeLaporan(Claim $claim, array $data, UploadedFile $foto, User $actor): FoodReview
    {
        $uploadedPath = null;

        try {
            return DB::transaction(function () use ($claim, $data, $foto, $actor, &$uploadedPath): FoodReview {
                $locked = $this->lockEligibleClaim($claim, $actor);

                $uploadedPath = $foto->store('review_proofs', 'public');

                $review = FoodReview::create([
                    'claim_id' => $locked->id,
                    'rating' => null,
                    'komentar' => $data['komentar'],
                    'jenis_feedback' => self::JENIS_LAPORAN,
                    'foto_bukti' => $uploadedPath,
                    'status_penanganan' => 'menunggu',
                    'tindak_lanjut' => null,
                ]);

                $this->notifyAdministrators($locked);

                return $review;
            });
        } catch (\Throwable $e) {
            $this->deleteOrphanedUpload($uploadedPath);

            throw $e;
        }
    }

    /**
     * Kunci klaim milik penerima yang sedang bertindak dan pastikan layak diberi feedback:
     * sudah completed dan belum memiliki feedback.
     *
     * @throws DomainException
     */
    private function lockEligibleClaim(Claim $claim, User $actor): Claim
    {
        $recipientId = $actor->recipientProfile?->id;

        abort_unless($recipientId !== null && (int) $claim->recipient_id === (int) $recipientId, 403);

        $locked = Claim::lockForUpdate()->with('post')->findOrFail($claim->id);

        if (! in_array($locked->status, ClaimStatus::GROUPS['selesai'], true)) {
            throw new DomainException('Klaim belum selesai.');
        }

        if ($locked->foodReview()->exists()) {
            throw new DomainException('Klaim sudah memiliki feedback.');
        }

        return $locked;
    }

    /**
     * Teruskan laporan ke seluruh Administrator aktif.
     */
    private function notifyAdministrators(Claim $locked): void
    {
        $administratorIds = User::query()
            ->where('role', Role::Administrator->value)
            ->where('status_akun', AccountStatus::Aktif->value)
            ->pluck('id');

        foreach ($administratorIds as $administratorId) {
            InAppNotification::create([
                'user_id' => $administratorId,
                'judul' => 'Laporan Makanan Tidak Layak',
                'pesan' => 'Penerima melaporkan makanan "'.$locked->post?->judul ?? 'makanan'.'" tidak layak. Silakan tindaklanjuti laporan.',
                'tipe' => NotificationType::Report->value,
            ]);
        }
    }

    private function deleteOrphanedUpload(?string $uploadedPath): void
    {
        if (is_string($uploadedPath) && $uploadedPath !== '' && Storage::disk('public')->exists($uploadedPath)) {
            Storage::disk('public')->delete($uploadedPath);
        }
    }
}
