<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Models\Claim;
use App\Models\CourierDetail;
use App\Models\InAppNotification;
use App\Models\User;
use App\Support\ClaimCode;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ClaimPickupService
{
    private ?string $pendingUploadedPath = null;

    /**
     * Choose pickup method for an approved claim and record courier details if courier method is selected.
     *
     * @param  array{metode_pengambilan: string, platform?: string, nama_pengemudi?: string, no_kendaraan?: string, kode_verifikasi_kurir?: string}  $data
     *
     * @throws DomainException
     */
    public function choosePickupMethod(Claim $claim, array $data, ?UploadedFile $fotoBukti, User $actor): Claim
    {
        $this->authorizeRecipientOwnership($claim, $actor);

        $metode = $data['metode_pengambilan'] ?? null;
        if (! is_string($metode) || ! in_array($metode, Claim::PICKUP_METHODS, true)) {
            throw new DomainException('Metode pengambilan tidak valid.');
        }

        $this->pendingUploadedPath = null;

        try {
            return DB::transaction(
                fn (): Claim => $this->processPickupMethod($claim, $data, $fotoBukti)
            );
        } catch (\Throwable $e) {
            $this->deleteStoredProof($this->pendingUploadedPath);

            throw $e;
        } finally {
            $this->pendingUploadedPath = null;
        }
    }

    /**
     * Execute the locked pickup method update inside an active database transaction.
     *
     * @param  array{metode_pengambilan: string, platform?: string, nama_pengemudi?: string, no_kendaraan?: string, kode_verifikasi_kurir?: string}  $data
     *
     * @throws DomainException
     */
    private function processPickupMethod(Claim $claim, array $data, ?UploadedFile $fotoBukti): Claim
    {
        $lockedClaim = Claim::lockForUpdate()->with(['post.donor', 'recipient'])->findOrFail($claim->id);

        $this->ensureClaimEligibleForPickupMethod($lockedClaim);

        $metode = $data['metode_pengambilan'];
        $isKurir = in_array($metode, [Claim::METHOD_KURIR_ONLINE, 'kurir'], true);

        if ($isKurir) {
            $this->storeCourierDetails($lockedClaim, $data, $fotoBukti);
        }

        if (! $isKurir) {
            $this->clearCourierDetails($lockedClaim);
        }

        $this->persistPickupMethod($lockedClaim, $metode);
        $this->notifyDonor($lockedClaim, $metode, $data);

        return $lockedClaim;
    }

    /**
     * Verify all domain preconditions before recording a pickup method.
     *
     * @throws DomainException
     */
    private function ensureClaimEligibleForPickupMethod(Claim $claim): void
    {
        if (! $claim->isApproved()) {
            throw new DomainException('Klaim belum disetujui.');
        }

        if ($claim->hasPickupMethod()) {
            throw new DomainException('Metode pengambilan sudah dipilih.');
        }

        if ($claim->isFoodExpired()) {
            throw new DomainException('Makanan sudah melewati batas konsumsi.');
        }
    }

    /**
     * Store courier proof image and persist courier driver details.
     *
     * @param  array{metode_pengambilan: string, platform?: string, nama_pengemudi?: string, no_kendaraan?: string, kode_verifikasi_kurir?: string}  $data
     *
     * @throws DomainException
     */
    private function storeCourierDetails(Claim $claim, array $data, ?UploadedFile $fotoBukti): void
    {
        if (! $fotoBukti) {
            throw new DomainException('Tangkapan layar pesanan kurir wajib diunggah.');
        }

        $uploadedPath = $fotoBukti->store('courier_proofs', 'public');
        $this->pendingUploadedPath = $uploadedPath;

        $existingCourier = CourierDetail::where('claim_id', $claim->id)->first();
        $this->deleteStoredProof($existingCourier?->foto_bukti);

        CourierDetail::updateOrCreate(
            ['claim_id' => $claim->id],
            [
                'platform' => $data['platform'],
                'nama_pengemudi' => $data['nama_pengemudi'],
                'no_kendaraan' => $data['no_kendaraan'],
                'kode_verifikasi_kurir' => $data['kode_verifikasi_kurir'],
                'foto_bukti' => $uploadedPath,
                'created_at' => now(),
            ]
        );
    }

    /**
     * Remove any stale courier record and proof image when self-pickup is chosen.
     */
    private function clearCourierDetails(Claim $claim): void
    {
        $existingCourier = CourierDetail::where('claim_id', $claim->id)->first();
        if (! $existingCourier) {
            return;
        }

        $this->deleteStoredProof($existingCourier->foto_bukti);
        $existingCourier->delete();
    }

    /**
     * Persist the chosen pickup method and generate a 6-digit code for self-pickup (PBI-12).
     */
    private function persistPickupMethod(Claim $claim, string $metode): void
    {
        $claim->metode_pengambilan = $metode;

        $isKurir = in_array($metode, [Claim::METHOD_KURIR_ONLINE, 'kurir'], true);
        if (! $isKurir && empty($claim->kode_verifikasi)) {
            $claim->kode_verifikasi = ClaimCode::generateUnique(
                fn (string $code): bool => Claim::where('kode_verifikasi', $code)->exists()
            );
        }

        $claim->save();
    }

    /**
     * Notify the food post's donor that the recipient has chosen a pickup method.
     *
     * @param  array{metode_pengambilan: string, platform?: string, nama_pengemudi?: string, no_kendaraan?: string, kode_verifikasi_kurir?: string}  $data
     */
    private function notifyDonor(Claim $claim, string $metode, array $data): void
    {
        $donorUserId = $claim->post?->donor?->user_id;
        if (! $donorUserId) {
            return;
        }

        $foodTitle = $claim->post?->judul ?? 'makanan';
        $isKurir = in_array($metode, [Claim::METHOD_KURIR_ONLINE, 'kurir'], true);
        $pesan = $isKurir
            ? 'Penerima telah memilih metode Kurir Online ('.$data['platform'].') untuk makanan "'.$foodTitle.'".'
            : 'Penerima telah memilih metode Ambil Sendiri untuk makanan "'.$foodTitle.'".';

        InAppNotification::create([
            'user_id' => $donorUserId,
            'judul' => 'Metode Pengambilan Ditentukan',
            'pesan' => $pesan,
            'tipe' => NotificationType::Claim->value,
        ]);
    }

    /**
     * Delete a stored courier proof image from public disk if present.
     */
    private function deleteStoredProof(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Ensure the claim belongs to the logged-in recipient.
     */
    private function authorizeRecipientOwnership(Claim $claim, User $actor): void
    {
        $recipientId = $actor->recipientProfile?->id;

        abort_unless($recipientId !== null && $claim->recipient_id === $recipientId, 403);
    }
}
