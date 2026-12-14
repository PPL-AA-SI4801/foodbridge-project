<?php

namespace App\Models;

use App\Enums\FoodPostStatus;
use App\Support\ClaimStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['judul', 'deskripsi', 'foto', 'jumlah_porsi', 'sisa_porsi', 'lokasi_penjemputan', 'alamat', 'catatan_kurir', 'lat', 'lng', 'batas_konsumsi', 'status', 'donor_id', 'category_id', 'alasan_penarikan', 'ditarik_at', 'ditarik_oleh'])]
#[WithoutTimestamps]
class FoodPost extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'batas_konsumsi' => 'datetime',
            'ditarik_at' => 'datetime',
            'status' => FoodPostStatus::class,
        ];
    }

    /**
     * Limit the query to posts that may appear in the recipient catalog.
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('status', FoodPostStatus::Tersedia->value)
            ->where('sisa_porsi', '>', 0)
            ->where('batas_konsumsi', '>', now());
    }

    /**
     * Limit the query to available posts that no recipient has claimed yet.
     */
    public function scopeAvailableForCatalog(Builder $query): void
    {
        $query->available()->doesntHave('claims');
    }

    /**
     * Limit the query to posts that have passed their consumption deadline
     * without overwriting posts that are already expired or withdrawn.
     */
    public function scopeExpired(Builder $query): void
    {
        $query->where('batas_konsumsi', '<=', now())
            ->whereNotIn('status', [
                FoodPostStatus::Kedaluwarsa->value,
                FoodPostStatus::Ditarik->value,
            ]);
    }

    /**
     * Determine whether this post has been withdrawn by an administrator.
     */
    public function isWithdrawn(): bool
    {
        return $this->status === FoodPostStatus::Ditarik;
    }

    /**
     * Determine whether this post is expired by status or consumption deadline.
     */
    public function isExpired(): bool
    {
        return $this->status === FoodPostStatus::Kedaluwarsa
            || ($this->batas_konsumsi !== null && $this->batas_konsumsi->isPast());
    }

    /**
     * Determine whether this post already has any approved claim.
     */
    public function hasApprovedClaims(): bool
    {
        return $this->claims()
            ->whereIn('status', ClaimStatus::GROUPS['disetujui'])
            ->exists();
    }

    /**
     * Determine whether this post is eligible to be withdrawn by an administrator.
     */
    public function canBeWithdrawn(): bool
    {
        return $this->status === FoodPostStatus::Tersedia
            && ! $this->isExpired()
            && ! $this->hasApprovedClaims();
    }

    /**
     * The donor profile that published this post.
     */
    public function donor(): BelongsTo
    {
        return $this->belongsTo(DonorProfile::class, 'donor_id');
    }

    /**
     * The nutrition category of the food in this post.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(FoodCategory::class, 'category_id');
    }

    /**
     * The administrator who withdrew this post, if any.
     */
    public function withdrawnBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditarik_oleh');
    }

    /**
     * The claims made on this post.
     */
    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class, 'post_id');
    }
}
