<?php

namespace App\Http\Controllers\Recipient;

use App\Enums\FoodSource;
use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Models\FoodPost;
use App\Models\RecipientProfile;
use App\Services\RecipientClaimService;
use App\Support\Geo;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class FoodCatalogController extends Controller
{
    /**
     * Display available food posts near the authenticated recipient.
     */
    public function index(Request $request, RecipientClaimService $claimService): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sumber_makanan' => ['nullable', 'string', 'max:100'],
            'jenis_usaha' => ['nullable', 'string', 'max:100'],
            'radius_km' => ['nullable', 'integer', 'in:5,10,25,50,100'],
        ]);

        $recipient = $this->recipientProfile($request);
        $recipientLocation = Geo::coordinate($recipient->lat, $recipient->lng);
        $search = trim($validated['q'] ?? '');
        $requestedSource = trim($validated['sumber_makanan'] ?? $validated['jenis_usaha'] ?? '');
        $selectedDonorType = FoodSource::tryFrom($requestedSource)?->value;
        $requestedRadiusKm = isset($validated['radius_km'])
            ? (int) $validated['radius_km']
            : null;
        $selectedRadiusKm = $recipientLocation !== null ? $requestedRadiusKm : null;
        $effectiveRadiusKm = $selectedRadiusKm;

        $foodPosts = FoodPost::query()
            ->availableForCatalog()
            ->with('donor')
            ->when(
                $selectedDonorType !== null,
                fn ($query) => $query->where('sumber_makanan', $selectedDonorType),
            )
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('judul', 'like', $term)
                        ->orWhere('deskripsi', 'like', $term)
                        ->orWhere('alamat', 'like', $term)
                        ->orWhere('sumber_makanan', 'like', $term)
                        ->orWhereHas('donor', fn ($donorQuery) => $donorQuery->where('nama_usaha', 'like', $term));
                });
            })
            ->orderBy('batas_konsumsi')
            ->orderBy('id')
            ->get()
            ->each(function (FoodPost $foodPost) use ($recipientLocation): void {
                $postLocation = Geo::coordinate($foodPost->lat, $foodPost->lng);
                $minutesLeft = max(1, (int) ceil(($foodPost->batas_konsumsi->getTimestamp() - now()->getTimestamp()) / 60));

                $foodPost->setAttribute(
                    'distance_km',
                    $recipientLocation !== null && $postLocation !== null
                        ? Geo::distanceKm($recipientLocation[0], $recipientLocation[1], $postLocation[0], $postLocation[1])
                        : null,
                );
                $foodPost->setAttribute('minutes_left', $minutesLeft);
                $foodPost->setAttribute('is_urgent', $minutesLeft <= 120);
                $foodPost->setAttribute('time_left_short', $this->timeLeftShort($minutesLeft));
            })
            ->when(
                $effectiveRadiusKm !== null,
                fn ($posts) => $posts->filter(
                    fn (FoodPost $foodPost) => $foodPost->distance_km !== null && $foodPost->distance_km <= $effectiveRadiusKm,
                ),
            )
            ->sort(function (FoodPost $left, FoodPost $right): int {
                $leftDistance = $left->getAttribute('distance_km') ?? PHP_FLOAT_MAX;
                $rightDistance = $right->getAttribute('distance_km') ?? PHP_FLOAT_MAX;

                return [
                    $leftDistance,
                    $left->batas_konsumsi->getTimestamp(),
                    $left->id,
                ] <=> [
                    $rightDistance,
                    $right->batas_konsumsi->getTimestamp(),
                    $right->id,
                ];
            })
            ->values();

        $availableCount = $foodPosts->count();

        $mapPosts = $foodPosts
            ->filter(fn (FoodPost $foodPost) => Geo::coordinate($foodPost->lat, $foodPost->lng) !== null)
            ->map(function (FoodPost $foodPost): array {
                $location = Geo::coordinate($foodPost->lat, $foodPost->lng);

                return [
                    'id' => $foodPost->id,
                    'judul' => $foodPost->judul,
                    'sumber' => $foodPost->sumber_makanan,
                    'lokasi' => $foodPost->lokasi_penjemputan,
                    'alamat' => $foodPost->alamat,
                    'catatan' => $foodPost->catatan_kurir,
                    'batas_konsumsi' => $foodPost->batas_konsumsi->format('d M Y, H:i'),
                    'donor' => $foodPost->donor?->nama_usaha,
                    'porsi' => $foodPost->sisa_porsi,
                    'lat' => $location[0],
                    'lng' => $location[1],
                    'distance_km' => $foodPost->distance_km,
                    'time_left' => $foodPost->time_left_short,
                    'is_urgent' => $foodPost->is_urgent,
                ];
            })
            ->values();

        $page = max(1, (int) $request->query('page', 1));
        $perPage = 9;

        $foodPosts = new LengthAwarePaginator(
            $foodPosts->forPage($page, $perPage)->values(),
            $availableCount,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ],
        );

        $donorTypes = collect(FoodSource::cases())
            ->map(fn (FoodSource $source): string => $source->value)
            ->all();

        $dailyClaimedPortions = (int) Claim::query()
            ->where('recipient_id', $recipient->id)
            ->whereDate('tanggal_klaim', today())
            ->sum('jumlah_porsi');
        $quota = $claimService->quotaSummary($recipient->id);

        return view('recipient.catalog.index', compact(
            'availableCount',
            'dailyClaimedPortions',
            'donorTypes',
            'effectiveRadiusKm',
            'foodPosts',
            'mapPosts',
            'quota',
            'recipient',
            'recipientLocation',
            'search',
            'selectedDonorType',
            'selectedRadiusKm',
        ));
    }

    /**
     * Format a compact remaining-time label.
     */
    private function timeLeftShort(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.'m';
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        return $remainingMinutes > 0
            ? $hours.'j '.$remainingMinutes.'m'
            : $hours.'j';
    }

    /**
     * Get the authenticated recipient's profile.
     */
    private function recipientProfile(Request $request): RecipientProfile
    {
        return $request->user()->recipientProfile()->firstOrFail();
    }
}
