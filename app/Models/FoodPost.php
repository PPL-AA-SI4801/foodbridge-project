<?php

namespace App\Models;

use App\Enums\FoodPostStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['judul', 'sumber_makanan', 'deskripsi', 'foto', 'jumlah_porsi', 'sisa_porsi', 'lokasi_penjemputan', 'alamat', 'catatan_kurir', 'lat', 'lng', 'batas_konsumsi', 'status', 'donor_id', 'category_id'])]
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
     * Limit the query to posts that have passed their consumption deadline.
     */
    public function scopeExpired(Builder $query): void
    {
        $query->where('batas_konsumsi', '<=', now())
            ->where('status', '!=', FoodPostStatus::Kedaluwarsa->value);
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
     * The claims made on this post.
     */
    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class, 'post_id');
    }
}
