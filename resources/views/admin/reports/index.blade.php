@php
    $inputClasses = 'block w-full rounded-lg border border-input bg-white px-3 py-2 text-sm text-foreground shadow-xs transition placeholder:text-muted-foreground/70 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20';

    $metodeLabel = fn ($metode) => match ($metode) {
        'ambil_sendiri' => 'Ambil Sendiri',
        'kurir_online' => 'Kurir Online',
        null, '' => '—',
        default => ucfirst(str_replace('_', ' ', (string) $metode)),
    };

    $cards = [
        'menunggu' => ['label' => 'Laporan Baru', 'hint' => 'Perlu ditinjau', 'icon' => 'triangle-alert'],
        'diproses' => ['label' => 'Sedang Diproses', 'hint' => 'Sedang diinvestigasi', 'icon' => 'clock'],
        'selesai' => ['label' => 'Selesai Ditangani', 'hint' => 'Sudah ada tindak lanjut', 'icon' => 'check'],
    ];
@endphp

<x-app-layout padded title="Laporan Makanan Tidak Layak" :pending-verifications="$pendingVerifications">
    <x-flash />

    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold">Laporan Makanan Tidak Layak</h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Tinjau laporan dari penerima, catat hasil investigasi, dan tindak lanjuti pelanggaran.
            </p>
        </div>
    </div>

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        @foreach ($cards as $key => $card)
            @php
                $isActive = $activeStatus === $key;
            @endphp
            <a
                href="{{ route('admin.reports.index', $isActive ? array_filter(['q' => $search]) : array_filter(['status' => $key, 'q' => $search])) }}"
                @class([
                    'group rounded-xl border bg-card p-4 transition focus:outline-none focus:ring-2 focus:ring-primary/30',
                    'border-primary ring-2 ring-primary/15' => $isActive,
                    'border-border hover:border-primary/30' => ! $isActive,
                ])
                dusk="report-summary-{{ $key }}"
            >
                <div class="flex items-start justify-between gap-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">{{ $card['label'] }}</p>
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-border bg-muted text-muted-foreground">
                        <x-icon :name="$card['icon']" class="h-4 w-4" />
                    </span>
                </div>
                <p class="mt-3 text-2xl font-semibold text-foreground">{{ number_format($summary[$key] ?? 0, 0, ',', '.') }}</p>
                <p class="mt-0.5 text-xs text-muted-foreground">{{ $card['hint'] }}</p>
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('admin.reports.index') }}" class="mb-6 rounded-xl border border-border bg-card p-4">
        @if ($activeStatus)
            <input type="hidden" name="status" value="{{ $activeStatus }}" />
        @endif

        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="flex-1">
                <label for="q" class="sr-only">Cari laporan</label>
                <input
                    id="q"
                    name="q"
                    type="search"
                    value="{{ $search }}"
                    placeholder="Cari makanan, nama usaha donor, atau lembaga pelapor..."
                    class="{{ $inputClasses }}"
                    dusk="report-search"
                />
            </div>

            <div class="flex gap-2">
                <button
                    type="submit"
                    class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90"
                    dusk="report-filter-submit"
                >
                    <x-icon name="search" class="h-4 w-4" />
                    Filter
                </button>

                @if ($search !== '' || $activeStatus !== null)
                    <a
                        href="{{ route('admin.reports.index') }}"
                        class="inline-flex items-center justify-center rounded-lg border border-input bg-card px-4 py-2 text-sm font-medium transition-colors hover:bg-accent"
                        dusk="report-filter-reset"
                    >
                        Reset
                    </a>
                @endif
            </div>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-border pt-4">
            <a
                href="{{ route('admin.reports.index', array_filter(['q' => $search])) }}"
                @class([
                    'inline-flex items-center rounded-full border px-3 py-1 text-xs font-medium transition',
                    'border-primary bg-primary text-primary-foreground' => $activeStatus === null,
                    'border-border bg-card text-muted-foreground hover:bg-accent' => $activeStatus !== null,
                ])
                dusk="report-filter-all"
            >
                Semua
            </a>

            @foreach (\App\Support\ReportStatus::LABELS as $key => $label)
                <a
                    href="{{ route('admin.reports.index', array_filter(['status' => $key, 'q' => $search])) }}"
                    @class([
                        'inline-flex items-center rounded-full border px-3 py-1 text-xs font-medium transition',
                        'border-primary bg-primary text-primary-foreground' => $activeStatus === $key,
                        'border-border bg-card text-muted-foreground hover:bg-accent' => $activeStatus !== $key,
                    ])
                    dusk="report-filter-{{ $key }}"
                >
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </form>

    @if ($reports->isEmpty())
        <div class="rounded-lg border border-border bg-card p-10 text-center" dusk="report-empty-state">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <x-icon name="triangle-alert" class="h-6 w-6" />
            </div>
            <h2 class="mt-4 text-base font-semibold">Belum ada laporan</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Tidak ada laporan makanan tidak layak yang sesuai dengan pencarian atau filter.
            </p>
        </div>
    @else
        <div class="overflow-hidden rounded-lg border border-border bg-card">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <caption class="sr-only">Daftar laporan makanan tidak layak</caption>

                    <thead class="bg-muted text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                        <tr>
                            <th scope="col" class="px-6 py-3">Nama Makanan</th>
                            <th scope="col" class="px-6 py-3">Donor</th>
                            <th scope="col" class="px-6 py-3">Pihak Pelapor</th>
                            <th scope="col" class="px-6 py-3">Tanggal &amp; Waktu Lapor</th>
                            <th scope="col" class="px-6 py-3">Status</th>
                            <th scope="col" class="px-6 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-border">
                        @foreach ($reports as $report)
                            @php
                                $post = $report->claim?->post;
                                $donor = $post?->donor;
                                $recipient = $report->claim?->recipient;
                                $isFinished = \App\Support\ReportStatus::isFinished($report->status_penanganan);
                                $reportedAt = $report->created_at?->copy()->timezone('Asia/Jakarta');
                            @endphp

                            <tr class="transition-colors hover:bg-muted/50" dusk="report-row-{{ $report->id }}">
                                <td class="px-6 py-4">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <div class="relative flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-muted">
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
                                        <div class="min-w-0">
                                            <p class="max-w-[18rem] truncate font-medium text-foreground" title="{{ $post?->judul }}">
                                                {{ $post?->judul ?? 'Postingan tidak tersedia' }}
                                            </p>
                                            <p class="mt-0.5 text-xs text-muted-foreground">
                                                {{ $report->claim?->jumlah_porsi ?? 0 }} porsi &middot; {{ $metodeLabel($report->claim?->metode_pengambilan) }}
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-6 py-4">
                                    <div class="max-w-[14rem] truncate font-medium text-foreground" title="{{ $donor?->nama_usaha }}">
                                        {{ $donor?->nama_usaha ?? '—' }}
                                    </div>
                                    <div class="mt-0.5 text-xs text-muted-foreground">{{ $donor?->jenis_usaha ?? '—' }}</div>
                                </td>

                                <td class="px-6 py-4">
                                    <div class="max-w-[14rem] truncate font-medium text-foreground" title="{{ $recipient?->nama_lembaga }}">
                                        {{ $recipient?->nama_lembaga ?? '—' }}
                                    </div>
                                    <div class="mt-0.5 text-xs text-muted-foreground">{{ $recipient?->user?->nama ?? '—' }}</div>
                                </td>

                                <td class="whitespace-nowrap px-6 py-4 text-xs text-muted-foreground">
                                    {{ $reportedAt?->format('d/m/Y H:i') ?? '—' }} WIB
                                </td>

                                <td class="whitespace-nowrap px-6 py-4">
                                    <span
                                        class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ \App\Support\ReportStatus::badgeClass($report->status_penanganan) }}"
                                        dusk="report-status-{{ $report->id }}"
                                    >
                                        {{ \App\Support\ReportStatus::label($report->status_penanganan) }}
                                    </span>
                                </td>

                                <td class="whitespace-nowrap px-6 py-4 text-right">
                                    <a
                                        href="{{ route('admin.reports.show', $report) }}"
                                        @class([
                                            'inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold transition focus:outline-none focus:ring-2 focus:ring-primary/30',
                                            'bg-primary text-primary-foreground hover:bg-primary/90' => ! $isFinished,
                                            'border border-border bg-card text-foreground hover:bg-accent' => $isFinished,
                                        ])
                                        dusk="{{ $isFinished ? 'report-detail-'.$report->id : 'report-review-'.$report->id }}"
                                    >
                                        <x-icon :name="$isFinished ? 'eye' : 'search'" class="h-3.5 w-3.5" />
                                        {{ $isFinished ? 'Detail' : 'Tinjau' }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($reports->hasPages())
                <div class="border-t border-border px-6 py-4">
                    {{ $reports->onEachSide(1)->links() }}
                </div>
            @endif
        </div>
    @endif
</x-app-layout>
