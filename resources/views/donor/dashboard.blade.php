@php
    $totalPortions = (int) ($totalPortionsDistributed ?? 0);
    $completedClaims = (int) ($completedClaimsCount ?? 0);
    $helpedRecipients = (int) ($helpedRecipientsCount ?? 0);
    $beneficiaries = (int) ($estimatedBeneficiaries ?? $totalPortions);
    $availablePosts = (int) ($availablePostsCount ?? 0);
    $totalPosts = (int) ($totalPostsCount ?? 0);
    $pendingClaims = (int) ($pendingClaimsCount ?? 0);
    $approvedClaims = (int) ($approvedClaimsCount ?? 0);
    $trendItems = collect($trendChartData ?? []);
    $categoryItems = collect($categoryChartData ?? []);
    $recentItems = collect($recentCompletedClaims ?? []);
    $isFilterActive = (bool) ($hasDateFilter ?? false);
    $exportQuery = array_filter(
        request()->only(['start_datetime', 'end_datetime']),
        fn ($value): bool => is_string($value) && trim($value) !== ''
    );

    $inputClasses = 'mt-1.5 block w-full rounded-lg border border-input bg-white px-3.5 py-2 text-sm text-foreground shadow-xs transition placeholder:text-muted-foreground/70 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20';
@endphp

<x-app-layout>
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="mb-6 rounded-md border border-[#86EFAC] bg-[#DCFCE7] px-4 py-3 text-sm font-medium text-[#166534]">
                {{ session('status') }}
            </div>
        @endif

        @if (session('error'))
            <div class="mb-6 rounded-md border border-[#FCA5A5] bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#B91C1C]">
                {{ session('error') }}
            </div>
        @endif

        @if ($errors->any())
            <div
                dusk="dashboard-filter-error"
                role="alert"
                class="mb-6 flex items-start gap-3 rounded-xl border border-[#FCA5A5] bg-[#FEE2E2] px-4 py-3.5 text-sm font-medium text-[#B91C1C]"
            >
                <x-icon name="triangle-alert" class="mt-0.5 h-4 w-4 shrink-0" />
                <div>
                    <p class="font-semibold">Filter periode tanggal dan waktu tidak valid:</p>
                    <ul class="mt-1 list-disc space-y-0.5 pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        {{-- Header & Sambutan Donor Hub --}}
        <section class="mb-6 overflow-hidden rounded-2xl border border-border bg-card p-6 sm:p-8">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-primary">
                        Donor Hub · Dashboard Dampak Penyaluran (SDG 2)
                    </p>
                    <h1 class="mt-2 text-2xl font-semibold tracking-tight text-foreground">
                        {{ __('Selamat datang, :nama', ['nama' => auth()->user()->nama]) }}
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        @if ($donorProfile)
                            Pantau kontribusi penyaluran makanan usaha <strong class="text-foreground">{{ $donorProfile->nama_usaha }}</strong> ({{ $donorProfile->jenis_usaha }}) kepada lembaga penerima manfaat.
                        @else
                            {{ __('Anda masuk sebagai :role.', ['role' => ucfirst(auth()->user()->role->value)]) }}
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <a
                        href="{{ route('donor.food-posts.index') }}"
                        class="inline-flex items-center justify-center gap-1.5 rounded-md bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90"
                    >
                        <x-icon name="package" class="h-4 w-4" />
                        {{ __('Posting Makanan') }}
                    </a>

                    <a
                        href="{{ route('donor.export', $exportQuery) }}"
                        dusk="export-excel-button"
                        class="inline-flex items-center justify-center gap-1.5 rounded-md border border-border bg-card px-4 py-2 text-sm font-semibold text-foreground transition hover:bg-accent"
                    >
                        <x-icon name="file-text" class="h-4 w-4" />
                        {{ __('Export Excel') }}
                    </a>

                    @if (\Illuminate\Support\Facades\Route::has('donor.claims.index'))
                        <a
                            href="{{ route('donor.claims.index') }}"
                            class="inline-flex items-center justify-center gap-1.5 rounded-md bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90"
                        >
                            <x-icon name="clipboard-check" class="h-4 w-4" />
                            {{ __('Klaim Masuk') }}
                        </a>
                    @endif

                    @if (\Illuminate\Support\Facades\Route::has('donor.requests.index'))
                        <a
                            href="{{ route('donor.requests.index') }}"
                            class="inline-flex items-center justify-center gap-1.5 rounded-md border border-border bg-card px-4 py-2 text-sm font-semibold text-foreground transition hover:bg-accent"
                        >
                            <x-icon name="message-square" class="h-4 w-4" />
                            {{ __('Request Board') }}
                        </a>
                    @endif

                    <a
                        href="{{ route('profile.edit') }}"
                        class="inline-flex items-center justify-center rounded-md border border-border bg-card px-4 py-2 text-sm font-semibold text-foreground transition hover:bg-accent"
                        dusk="profile-link"
                    >
                        {{ __('Profil Saya') }}
                    </a>

                    <form method="POST" action="{{ route('logout') }}" dusk="logout-form">
                        @csrf
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center rounded-md border border-border bg-card px-4 py-2 text-sm font-semibold text-foreground transition hover:bg-accent"
                            dusk="logout-button"
                        >
                            {{ __('Keluar') }}
                        </button>
                    </form>
                </div>
            </div>
        </section>

        {{-- Panel Filter Rentang Tanggal dan Waktu --}}
        <section
            aria-labelledby="donor-filter-period-heading"
            class="mb-6 rounded-2xl border border-border bg-card p-5"
        >
            <div class="mb-4 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-accent text-primary">
                        <x-icon name="clock" class="h-4 w-4" />
                    </span>
                    <div>
                        <h2 id="donor-filter-period-heading" class="text-sm font-semibold text-foreground">
                            Filter Periode Tanggal &amp; Waktu Penyaluran
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Saring total porsi tersalurkan, grafik dampak, dan riwayat serah terima milik usaha Anda berdasarkan waktu penyelesaian klaim.
                        </p>
                    </div>
                </div>

                @if ($isFilterActive)
                    <span dusk="active-period-badge" class="inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-1 text-xs font-medium text-foreground">
                        <x-icon name="filter" class="h-3.5 w-3.5 text-primary" />
                        Filter:
                        {{ $startAt ? $startAt->format('d/m/Y H:i') : 'Awal' }}
                        &ndash;
                        {{ $endAt ? $endAt->format('d/m/Y H:i') : 'Sekarang' }}
                    </span>
                @endif
            </div>

            <form method="GET" action="{{ route('dashboard.donor') }}" class="grid gap-4 sm:grid-cols-12 sm:items-end">
                <div class="sm:col-span-4">
                    <label for="start_datetime" class="block text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                        Tanggal &amp; Waktu Mulai
                    </label>
                    <input
                        id="start_datetime"
                        name="start_datetime"
                        type="datetime-local"
                        dusk="filter-start-datetime"
                        value="{{ old('start_datetime', $startDatetimeInput ?? '') }}"
                        class="{{ $inputClasses }}"
                    />
                </div>

                <div class="sm:col-span-4">
                    <label for="end_datetime" class="block text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                        Tanggal &amp; Waktu Selesai
                    </label>
                    <input
                        id="end_datetime"
                        name="end_datetime"
                        type="datetime-local"
                        dusk="filter-end-datetime"
                        value="{{ old('end_datetime', $endDatetimeInput ?? '') }}"
                        class="{{ $inputClasses }}"
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2 sm:col-span-4">
                    <button
                        type="submit"
                        dusk="filter-submit"
                        class="inline-flex flex-1 items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-xs font-semibold text-primary-foreground transition hover:bg-primary/90 focus:outline-none focus:ring-2 focus:ring-primary/30"
                    >
                        <x-icon name="filter" class="h-4 w-4" />
                        Terapkan Filter
                    </button>

                    @if ($isFilterActive || old('start_datetime') || old('end_datetime'))
                        <a
                            href="{{ route('dashboard.donor') }}"
                            dusk="filter-reset"
                            class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-border bg-background px-3.5 py-2.5 text-xs font-semibold text-foreground transition hover:bg-accent"
                        >
                            <x-icon name="x" class="h-3.5 w-3.5" />
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Kartu Ringkasan Dampak Utama (KPI) Milik Donor (FR-14) --}}
        <section aria-label="Ringkasan Dampak Penyaluran Donor" class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div dusk="kpi-total-portions" class="rounded-2xl border border-border bg-card p-5 shadow-xs">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            Total Porsi Tersalurkan
                        </p>
                        <p dusk="kpi-total-portions-value" class="mt-2.5 text-3xl font-bold tracking-tight text-primary">
                            {{ number_format($totalPortions, 0, ',', '.') }}
                        </p>
                    </div>
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-accent text-primary">
                        <x-icon name="utensils-crossed" class="h-5 w-5" />
                    </span>
                </div>
                <p class="mt-2 text-xs text-muted-foreground">
                    Akumulasi porsi makanan milik Anda yang telah selesai diserahterimakan
                </p>
            </div>

            <div dusk="kpi-helped-recipients" class="rounded-2xl border border-border bg-card p-5 shadow-xs">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            Penerima Aktif Terbantu
                        </p>
                        <p dusk="kpi-helped-recipients-value" class="mt-2.5 text-3xl font-bold tracking-tight text-foreground">
                            {{ number_format($helpedRecipients, 0, ',', '.') }}
                        </p>
                    </div>
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-muted text-foreground">
                        <x-icon name="building-2" class="h-5 w-5" />
                    </span>
                </div>
                <p class="mt-2 text-xs text-muted-foreground">
                    Jumlah lembaga sosial / panti asuhan yang menerima penyaluran makanan Anda
                </p>
            </div>

            <div dusk="kpi-estimated-beneficiaries" class="rounded-2xl border border-border bg-card p-5 shadow-xs">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            Estimasi Penerima Manfaat
                        </p>
                        <p dusk="kpi-estimated-beneficiaries-value" class="mt-2.5 text-3xl font-bold tracking-tight text-foreground">
                            {{ number_format($beneficiaries, 0, ',', '.') }}
                        </p>
                    </div>
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-accent text-primary">
                        <x-icon name="users" class="h-5 w-5" />
                    </span>
                </div>
                <p class="mt-2 text-xs text-muted-foreground">
                    Estimasi individu yang terbantu dari porsi makanan yang Anda salurkan
                </p>
            </div>

            <div dusk="kpi-completed-claims" class="rounded-2xl border border-border bg-card p-5 shadow-xs">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            Total Penyaluran Selesai
                        </p>
                        <p dusk="kpi-completed-claims-value" class="mt-2.5 text-3xl font-bold tracking-tight text-foreground">
                            {{ number_format($completedClaims, 0, ',', '.') }}
                        </p>
                    </div>
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-muted text-foreground">
                        <x-icon name="clipboard-check" class="h-5 w-5" />
                    </span>
                </div>
                <p class="mt-2 text-xs text-muted-foreground">
                    Postingan tersedia: <strong class="text-foreground">{{ $availablePosts }}</strong>/{{ $totalPosts }} · Klaim menunggu: <strong class="text-foreground">{{ $pendingClaims }}</strong>
                </p>
            </div>
        </section>

        {{-- Visualisasi Grafik Dampak Penyaluran Donor --}}
        <section aria-label="Grafik Dampak Penyaluran Donor" class="mb-6 grid gap-6 lg:grid-cols-2">
            {{-- Grafik 1: Tren Penyaluran Porsi Makanan --}}
            <div dusk="chart-trend-section" class="flex flex-col justify-between rounded-2xl border border-border bg-card p-6">
                <div>
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-base font-semibold text-foreground">
                                Grafik Tren Penyaluran Porsi Makanan
                            </h2>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                Perkembangan jumlah porsi makanan milik usaha Anda yang berhasil diserahterimakan.
                            </p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-accent px-2.5 py-1 text-xs font-semibold text-primary">
                            {{ number_format($totalPortions, 0, ',', '.') }} porsi
                        </span>
                    </div>

                    @if ($trendItems->isEmpty())
                        <div
                            dusk="dashboard-empty-state"
                            class="mt-6 flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-background px-6 py-10 text-center"
                        >
                            <span class="flex h-12 w-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                <x-icon name="package" class="h-6 w-6" />
                            </span>
                            <p class="mt-3 text-sm font-semibold text-foreground">
                                Belum ada data penyaluran makanan
                            </p>
                            <p class="mt-1 max-w-sm text-xs text-muted-foreground">
                                Belum ada penyaluran yang selesai pada periode ini. Grafik dampak penyaluran Anda akan muncul setelah klaim makanan selesai diserahterimakan.
                            </p>
                        </div>
                    @else
                        <div class="mt-5 space-y-3" role="list" aria-label="Data grafik tren penyaluran donor">
                            @foreach ($trendItems as $point)
                                <div class="rounded-xl border border-border/70 bg-background p-3" role="listitem">
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="font-semibold text-foreground">{{ $point['label'] }}</span>
                                        <span class="font-medium text-muted-foreground">
                                            <strong class="text-primary">{{ number_format($point['portions'], 0, ',', '.') }} porsi</strong>
                                            · {{ $point['claims'] }} klaim selesai
                                        </span>
                                    </div>
                                    <div class="mt-2 h-2.5 w-full overflow-hidden rounded-full bg-muted">
                                        <div
                                            class="h-full rounded-full bg-primary transition-all duration-300"
                                            style="width: {{ max(6, $point['percentage']) }}%"
                                        ></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- Grafik 2: Distribusi Porsi per Kategori Gizi --}}
            <div dusk="chart-category-section" class="flex flex-col justify-between rounded-2xl border border-border bg-card p-6">
                <div>
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-base font-semibold text-foreground">
                                Grafik Distribusi Porsi per Kategori Gizi
                            </h2>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                Komposisi porsi makanan yang Anda salurkan berdasarkan kategori gizi.
                            </p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-foreground">
                            {{ $categoryItems->count() }} kategori
                        </span>
                    </div>

                    @if ($categoryItems->isEmpty())
                        <div class="mt-6 flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-background px-6 py-10 text-center">
                            <span class="flex h-12 w-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                <x-icon name="tags" class="h-6 w-6" />
                            </span>
                            <p class="mt-3 text-sm font-semibold text-foreground">
                                Belum ada distribusi kategori gizi
                            </p>
                            <p class="mt-1 max-w-sm text-xs text-muted-foreground">
                                Distribusi porsi per kategori gizi belum tersedia karena belum terdapat klaim selesai pada periode yang dipilih.
                            </p>
                        </div>
                    @else
                        <div class="mt-5 space-y-3" role="list" aria-label="Data grafik distribusi kategori gizi donor">
                            @foreach ($categoryItems as $cat)
                                <div class="rounded-xl border border-border/70 bg-background p-3" role="listitem">
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="inline-flex items-center gap-1.5 font-semibold text-foreground">
                                            <x-icon name="package" class="h-3.5 w-3.5 text-primary" />
                                            {{ $cat['category'] }}
                                        </span>
                                        <span class="font-medium text-muted-foreground">
                                            <strong class="text-foreground">{{ number_format($cat['portions'], 0, ',', '.') }} porsi</strong>
                                            ({{ $cat['percentage'] }}% · {{ $cat['claims'] }} klaim)
                                        </span>
                                    </div>
                                    <div class="mt-2 h-2.5 w-full overflow-hidden rounded-full bg-muted">
                                        <div
                                            class="h-full rounded-full bg-secondary transition-all duration-300"
                                            style="width: {{ max(6, $cat['percentage']) }}%"
                                        ></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </section>

        {{-- Daftar Riwayat Serah Terima Terbaru Milik Donor (NFR-07) --}}
        <section
            dusk="recent-distributions-section"
            aria-labelledby="donor-recent-distributions-heading"
            class="overflow-hidden rounded-2xl border border-border bg-card"
        >
            <div class="flex flex-col gap-2 border-b border-border px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="donor-recent-distributions-heading" class="text-base font-semibold text-foreground">
                        Riwayat Serah Terima Makanan Terbaru (Klaim Selesai)
                    </h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        Catatan penyaluran makanan milik usaha Anda yang telah diterima oleh lembaga penerima manfaat.
                    </p>
                </div>

                @if (\Illuminate\Support\Facades\Route::has('donor.claims.index'))
                    <a
                        href="{{ route('donor.claims.index') }}"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-primary hover:text-primary/80"
                    >
                        Kelola klaim masuk
                        <x-icon name="chevron-right" class="h-3.5 w-3.5" />
                    </a>
                @endif
            </div>

            @if ($recentItems->isEmpty())
                <div class="p-8 text-center">
                    <p class="text-sm font-medium text-foreground">
                        Belum ada data penyaluran pada periode tersebut.
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Riwayat serah terima makanan yang telah selesai akan tercatat di sini secara utuh.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border text-sm">
                        <caption class="sr-only">Daftar riwayat serah terima makanan selesai milik Donor</caption>
                        <thead class="bg-muted text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                            <tr>
                                <th scope="col" class="px-6 py-3">Makanan &amp; Kategori</th>
                                <th scope="col" class="px-6 py-3">Lembaga Penerima</th>
                                <th scope="col" class="px-6 py-3">Porsi Tersalurkan</th>
                                <th scope="col" class="px-6 py-3">Metode Pengambilan</th>
                                <th scope="col" class="px-6 py-3">Waktu Selesai</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($recentItems as $claim)
                                <tr class="transition-colors hover:bg-muted/40">
                                    <td class="px-6 py-3.5">
                                        <div class="font-medium text-foreground">{{ $claim->post?->judul ?? '—' }}</div>
                                        <div class="mt-0.5 text-xs text-muted-foreground">
                                            {{ $claim->post?->category?->nama_kategori ?? 'Tanpa Kategori' }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-3.5">
                                        <div class="font-medium text-foreground">{{ $claim->recipient?->nama_lembaga ?? '—' }}</div>
                                        <div class="mt-0.5 text-xs text-muted-foreground">{{ $claim->recipient?->jenis_lembaga }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3.5 font-semibold text-primary">
                                        {{ number_format((int) $claim->jumlah_porsi, 0, ',', '.') }} porsi
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3.5 text-xs text-muted-foreground">
                                        {{ $claim->metode_pengambilan === 'kurir_online' ? 'Kurir Online' : 'Ambil Sendiri' }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3.5 text-xs text-muted-foreground">
                                        {{ $claim->completed_at ? $claim->completed_at->format('d/m/Y H:i') : ($claim->tanggal_klaim?->format('d/m/Y') ?? '—') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
