@php
    $inputClasses = 'block w-full rounded-xl border border-input bg-white px-3.5 py-2 text-sm text-foreground shadow-xs transition placeholder:text-muted-foreground/70 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20';

    $hasFilters = $search !== '' || $selectedJenis !== null || $selectedRating !== null;

    $laporanStatuses = [
        'menunggu' => ['label' => 'Menunggu Penanganan', 'class' => 'bg-[#FEF9C3] text-[#854D0E] border-[#FDE047]'],
        'diproses' => ['label' => 'Diproses', 'class' => 'bg-[#FCE7F3] text-[#9D174D] border-[#F9A8D4]'],
        'selesai' => ['label' => 'Selesai', 'class' => 'bg-[#DCFCE7] text-[#166534] border-[#86EFAC]'],
    ];

    $totalUlasan = (int) ($statistics->total_ulasan ?? 0);
    $totalLaporan = (int) ($statistics->total_laporan ?? 0);
    $laporanMenunggu = (int) ($statistics->laporan_menunggu ?? 0);
    $rataRating = $statistics->rata_rating !== null && $totalUlasan > 0
        ? number_format((float) $statistics->rata_rating, 1, ',', '.')
        : '—';

    $exportQuery = array_filter(
        request()->only(['start_datetime', 'end_datetime']),
        fn ($value): bool => is_string($value) && trim($value) !== ''
    );
@endphp

<x-app-layout title="Ulasan dan Laporan">
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-primary">Portal Donatur</p>
                <h1 class="mt-1.5 text-2xl font-semibold tracking-tight text-foreground">
                    {{ __('Ulasan dan Laporan') }}
                </h1>
                <p class="mt-1.5 max-w-2xl text-sm text-muted-foreground">
                    {{ __('Lihat ulasan dan laporan yang dikirim penerima untuk makanan yang Anda salurkan.') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <a
                    href="{{ route('donor.export', $exportQuery) }}"
                    dusk="export-excel-button"
                    class="inline-flex items-center justify-center gap-1.5 rounded-md border border-border bg-card px-4 py-2 text-sm font-semibold text-foreground transition hover:bg-accent"
                >
                    <x-icon name="file-text" class="h-4 w-4" />
                    {{ __('Export Excel') }}
                </a>
            </div>
        </div>

        <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="rounded-2xl border border-border bg-card p-4 sm:p-5" dusk="review-stat-total-ulasan">
                <div class="flex items-start justify-between gap-3">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Total Ulasan</p>
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-border bg-muted text-muted-foreground">
                        <x-icon name="star" class="h-4 w-4" />
                    </span>
                </div>
                <p class="mt-3 text-3xl font-semibold tracking-tight text-foreground">{{ number_format($totalUlasan, 0, ',', '.') }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Ulasan kualitas makanan</p>
            </div>

            <div class="rounded-2xl border border-border bg-card p-4 sm:p-5" dusk="review-stat-rata-rating">
                <div class="flex items-start justify-between gap-3">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Rating Rata-rata</p>
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-border bg-muted text-muted-foreground">
                        <x-icon name="star" class="h-4 w-4" />
                    </span>
                </div>
                <p class="mt-3 text-3xl font-semibold tracking-tight text-foreground">{{ $rataRating }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Dari seluruh ulasan</p>
            </div>

            <div class="rounded-2xl border border-border bg-card p-4 sm:p-5" dusk="review-stat-total-laporan">
                <div class="flex items-start justify-between gap-3">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Total Laporan</p>
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-border bg-muted text-muted-foreground">
                        <x-icon name="triangle-alert" class="h-4 w-4" />
                    </span>
                </div>
                <p class="mt-3 text-3xl font-semibold tracking-tight text-foreground">{{ number_format($totalLaporan, 0, ',', '.') }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Laporan makanan tidak layak</p>
            </div>

            <div class="rounded-2xl border border-border bg-card p-4 sm:p-5" dusk="review-stat-laporan-menunggu">
                <div class="flex items-start justify-between gap-3">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Menunggu Penanganan</p>
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-border bg-muted text-muted-foreground">
                        <x-icon name="clock" class="h-4 w-4" />
                    </span>
                </div>
                <p class="mt-3 text-3xl font-semibold tracking-tight text-foreground">{{ number_format($laporanMenunggu, 0, ',', '.') }}</p>
                <p class="mt-1 text-xs text-muted-foreground">Laporan yang perlu ditinjau admin</p>
            </div>
        </div>

        <form
            method="GET"
            action="{{ route('donor.reviews.index') }}"
            class="mb-6 rounded-2xl border border-border bg-card p-4 sm:p-5"
            x-data="{ jenis: @js($selectedJenis ?? '') }"
        >
            <div class="grid gap-3 md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] md:items-end">
                <div>
                    <label for="q" class="mb-1.5 block text-xs font-semibold text-foreground">Cari feedback</label>
                    <input
                        id="q"
                        name="q"
                        type="search"
                        value="{{ $search }}"
                        placeholder="Cari makanan, penerima, atau isi feedback..."
                        class="{{ $inputClasses }}"
                        dusk="review-filter-search"
                    />
                </div>

                <div>
                    <label for="jenis" class="mb-1.5 block text-xs font-semibold text-foreground">Jenis</label>
                    <select
                        id="jenis"
                        name="jenis"
                        class="{{ $inputClasses }}"
                        x-model="jenis"
                        dusk="review-filter-jenis"
                    >
                        <option value="">Semua Jenis</option>
                        <option value="ulasan" @selected($selectedJenis === 'ulasan')>Ulasan</option>
                        <option value="laporan" @selected($selectedJenis === 'laporan')>Laporan</option>
                    </select>
                </div>

                <div>
                    <label for="rating" class="mb-1.5 block text-xs font-semibold text-foreground">Rating</label>
                    <select
                        id="rating"
                        name="rating"
                        class="{{ $inputClasses }}"
                        x-bind:disabled="jenis === 'laporan'"
                        x-bind:class="{ 'cursor-not-allowed opacity-50': jenis === 'laporan' }"
                        dusk="review-filter-rating"
                    >
                        <option value="">Semua Rating</option>
                        @for ($rating = 1; $rating <= 5; $rating++)
                            <option value="{{ $rating }}" @selected($selectedRating === $rating)>{{ $rating }} Bintang</option>
                        @endfor
                    </select>
                    <p class="mt-1 text-[11px] text-muted-foreground">Hanya berlaku untuk ulasan.</p>
                </div>

                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground transition hover:bg-primary/90"
                        dusk="review-filter-submit"
                    >
                        <x-icon name="search" class="h-4 w-4" />
                        Filter
                    </button>

                    @if ($hasFilters)
                        <a
                            href="{{ route('donor.reviews.index') }}"
                            class="inline-flex h-10 items-center justify-center rounded-xl border border-border bg-card px-4 text-xs font-semibold text-foreground transition hover:bg-accent"
                            dusk="review-filter-reset"
                        >
                            Reset
                        </a>
                    @endif
                </div>
            </div>
        </form>

        <section class="overflow-hidden rounded-2xl border border-border bg-card" aria-labelledby="reviews-title">
            <div class="border-b border-border px-4 py-4 sm:px-6">
                <h2 id="reviews-title" class="text-sm font-semibold text-foreground">Daftar ulasan dan laporan masuk</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">Diurutkan dari feedback terbaru.</p>
            </div>

            @if ($reviews->isEmpty())
                <div class="p-6 sm:p-10">
                    <div class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-background px-6 py-12 text-center">
                        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-muted text-muted-foreground">
                            <x-icon name="star" class="h-7 w-7" />
                        </span>

                        @if ($hasFilters)
                            <h3 class="mt-4 text-sm font-semibold text-foreground">Tidak ada feedback yang sesuai dengan filter.</h3>
                            <p class="mt-1.5 max-w-sm text-xs leading-5 text-muted-foreground">
                                Coba ubah kata kunci, jenis, atau rating yang dipilih.
                            </p>
                            <a href="{{ route('donor.reviews.index') }}" class="mt-5 inline-flex items-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-primary-foreground transition hover:bg-primary/90">
                                Tampilkan semua feedback
                            </a>
                        @else
                            <h3 class="mt-4 text-sm font-semibold text-foreground">Belum ada ulasan atau laporan yang masuk.</h3>
                            <p class="mt-1.5 max-w-sm text-xs leading-5 text-muted-foreground">
                                Feedback dari penerima akan tampil di sini setelah mereka mengulas atau melaporkan makanan yang Anda salurkan.
                            </p>
                        @endif
                    </div>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border text-sm">
                        <thead class="bg-muted">
                            <tr class="text-left text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                <th class="px-4 py-3 sm:px-6">No</th>
                                <th class="px-4 py-3 sm:px-6">Makanan</th>
                                <th class="px-4 py-3 sm:px-6">Penerima</th>
                                <th class="px-4 py-3 sm:px-6">Jenis</th>
                                <th class="px-4 py-3 sm:px-6">Rating</th>
                                <th class="px-4 py-3 sm:px-6">Tgl. Kirim</th>
                                <th class="px-4 py-3 sm:px-6">Status</th>
                                <th class="px-4 py-3 text-right sm:px-6">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border bg-card">
                            @foreach ($reviews as $review)
                                @php
                                    $isLaporan = $review->jenis_feedback === 'laporan';
                                    $post = $review->claim?->post;
                                    $recipient = $review->claim?->recipient;
                                    $statusKey = (string) $review->status_penanganan;
                                    $status = $laporanStatuses[$statusKey] ?? null;
                                @endphp

                                <tr dusk="review-row-{{ $review->id }}">
                                    <td class="px-4 py-4 text-muted-foreground sm:px-6">
                                        {{ ($reviews->firstItem() ?? 1) + $loop->index }}
                                    </td>

                                    <td class="px-4 py-4 sm:px-6">
                                        <div class="flex min-w-0 items-center gap-3">
                                            <div class="relative flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-muted">
                                                <x-icon name="leaf" class="h-5 w-5 text-muted-foreground/35" />
                                                @if ($post?->foto)
                                                    <img
                                                        src="{{ asset('storage/'.$post->foto) }}"
                                                        alt="{{ $post->judul }}"
                                                        loading="lazy"
                                                        class="absolute inset-0 h-full w-full object-cover"
                                                        onerror="this.style.opacity='0'"
                                                    />
                                                @endif
                                            </div>
                                            <p class="min-w-0 max-w-[16rem] truncate font-medium text-foreground" title="{{ $post?->judul }}">
                                                {{ $post?->judul ?? 'Postingan tidak tersedia' }}
                                            </p>
                                        </div>
                                    </td>

                                    <td class="px-4 py-4 sm:px-6">
                                        <p class="max-w-[12rem] truncate text-sm text-foreground" title="{{ $recipient?->nama_lembaga }}">
                                            {{ $recipient?->nama_lembaga ?? 'Penerima tidak diketahui' }}
                                        </p>
                                    </td>

                                    <td class="px-4 py-4 sm:px-6">
                                        <span @class([
                                            'inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium',
                                            'bg-[#FEE2E2] text-[#B91C1C] border-[#FCA5A5]' => $isLaporan,
                                            'bg-[#DCFCE7] text-[#166534] border-[#86EFAC]' => ! $isLaporan,
                                        ])>
                                            {{ $isLaporan ? 'Laporan' : 'Ulasan' }}
                                        </span>
                                    </td>

                                    <td class="px-4 py-4 text-muted-foreground sm:px-6">
                                        @if (! $isLaporan && $review->rating !== null)
                                            <span class="inline-flex items-center gap-1 font-medium text-foreground">
                                                <x-icon name="star" class="h-3.5 w-3.5" />
                                                {{ $review->rating }}/5
                                            </span>
                                        @else
                                            <span aria-label="Tidak ada rating">—</span>
                                        @endif
                                    </td>

                                    <td class="px-4 py-4 text-muted-foreground sm:px-6">
                                        {{ $review->created_at?->format('d/m/Y') ?? '—' }}
                                    </td>

                                    <td class="px-4 py-4 sm:px-6">
                                        @if ($isLaporan && $status)
                                            <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $status['class'] }}">
                                                {{ $status['label'] }}
                                            </span>
                                        @else
                                            <span class="text-muted-foreground" aria-label="Tidak ada status">—</span>
                                        @endif
                                    </td>

                                    <td class="px-4 py-4 text-right sm:px-6">
                                        <a
                                            href="{{ route('donor.reviews.show', $review) }}"
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-2 text-xs font-semibold text-foreground transition hover:bg-accent focus:outline-none focus:ring-2 focus:ring-primary/30"
                                            dusk="review-detail-{{ $review->id }}"
                                        >
                                            <x-icon name="eye" class="h-3.5 w-3.5" />
                                            Detail
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($reviews->hasPages())
                    <div class="border-t border-border px-4 py-4 sm:px-6">
                        {{ $reviews->onEachSide(1)->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
</x-app-layout>
