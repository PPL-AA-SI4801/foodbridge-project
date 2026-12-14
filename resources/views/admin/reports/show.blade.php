@php
    $post = $report->claim?->post;
    $donor = $post?->donor;
    $donorUser = $donor?->user;
    $recipient = $report->claim?->recipient;
    $recipientUser = $recipient?->user;
    $isFinished = \App\Support\ReportStatus::isFinished($report->status_penanganan);
    $isDismissed = \App\Support\ReportStatus::isDismissed($report->tindak_lanjut);
    $reportedAt = $report->created_at?->copy()->timezone('Asia/Jakarta');
    $isDone = $report->claim?->completed_at?->copy()->timezone('Asia/Jakarta');

    $metodeLabel = match ($report->claim?->metode_pengambilan) {
        'ambil_sendiri' => 'Ambil Sendiri',
        'kurir_online' => 'Kurir Online',
        null, '' => '—',
        default => ucfirst(str_replace('_', ' ', (string) $report->claim?->metode_pengambilan)),
    };

    $donorActive = $donorUser?->status_akun === \App\Enums\AccountStatus::Aktif;
@endphp

<x-app-layout padded title="Tinjau Laporan Makanan" :pending-verifications="$pendingVerifications">
    <x-flash />

    <div class="mb-6">
        <a
            href="{{ route('admin.reports.index') }}"
            class="inline-flex items-center gap-1 text-sm text-muted-foreground transition-colors hover:text-foreground"
            dusk="report-back"
        >
            <x-icon name="chevron-right" class="h-4 w-4 rotate-180" />
            Kembali ke daftar laporan
        </a>

        <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ \App\Support\ReportStatus::badgeClass($report->status_penanganan) }}"
                        dusk="report-status-badge"
                    >
                        {{ \App\Support\ReportStatus::label($report->status_penanganan) }}
                    </span>
                    @if ($isDismissed)
                        <span class="inline-flex items-center rounded-full border border-border bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground">
                            Tidak terbukti
                        </span>
                    @endif
                </div>

                <h1 class="mt-2 text-2xl font-semibold text-foreground">
                    {{ $isFinished ? 'Detail Laporan Makanan' : 'Tinjau Laporan Makanan' }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Dilaporkan pada {{ $reportedAt?->format('d/m/Y H:i') ?? '—' }} WIB oleh
                    {{ $recipient?->nama_lembaga ?? 'penerima' }}.
                </p>
            </div>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="flex flex-col gap-6 lg:col-span-2">
            <section class="overflow-hidden rounded-xl border border-border bg-card" aria-labelledby="report-description-title">
                <div class="border-b border-border px-6 py-4">
                    <h2 id="report-description-title" class="text-base font-semibold">Deskripsi Aduan</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Isi laporan yang dikirim penerima.</p>
                </div>

                <div class="p-6">
                    <p class="whitespace-pre-line break-words text-sm leading-6 text-foreground" dusk="report-description">
                        {{ $report->komentar }}
                    </p>

                    @if ($report->foto_bukti)
                        <div class="mt-5 border-t border-border pt-4">
                            <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">Foto bukti</p>
                            <a
                                href="{{ asset('storage/'.$report->foto_bukti) }}"
                                target="_blank"
                                rel="noopener"
                                class="block overflow-hidden rounded-xl border border-border bg-muted"
                                dusk="report-evidence-link"
                            >
                                <img
                                    src="{{ asset('storage/'.$report->foto_bukti) }}"
                                    alt="Foto bukti laporan {{ $post?->judul }}"
                                    loading="lazy"
                                    class="h-64 w-full object-cover"
                                    onerror="this.style.opacity='0'"
                                    dusk="report-evidence"
                                />
                            </a>
                        </div>
                    @endif
                </div>
            </section>

            <section class="overflow-hidden rounded-xl border border-border bg-card" aria-labelledby="report-claim-title">
                <div class="border-b border-border px-6 py-4">
                    <h2 id="report-claim-title" class="text-base font-semibold">Klaim Terkait</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Data makanan dan klaim yang dilaporkan.</p>
                </div>

                <div class="p-6">
                    <div class="flex items-center gap-3">
                        <div class="relative flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-muted">
                            <x-icon name="leaf" class="h-6 w-6 text-muted-foreground/35" />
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
                            <p class="break-words text-sm font-semibold text-foreground" dusk="report-food-title">
                                {{ $post?->judul ?? 'Postingan tidak tersedia' }}
                            </p>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                {{ $post?->category?->nama_kategori ?? 'Tanpa kategori' }}
                            </p>
                        </div>
                    </div>

                    <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                        <div class="flex items-start justify-between gap-4 sm:block">
                            <dt class="text-muted-foreground">Jumlah porsi</dt>
                            <dd class="text-right font-medium text-foreground sm:mt-1 sm:text-left">{{ $report->claim?->jumlah_porsi ?? '—' }} porsi</dd>
                        </div>
                        <div class="flex items-start justify-between gap-4 sm:block">
                            <dt class="text-muted-foreground">Metode pengambilan</dt>
                            <dd class="text-right font-medium text-foreground sm:mt-1 sm:text-left">{{ $metodeLabel }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-4 sm:block">
                            <dt class="text-muted-foreground">Tanggal selesai klaim</dt>
                            <dd class="text-right font-medium text-foreground sm:mt-1 sm:text-left">
                                {{ $isDone?->format('d/m/Y H:i') ?? '—' }}
                            </dd>
                        </div>
                        <div class="flex items-start justify-between gap-4 sm:block">
                            <dt class="text-muted-foreground">Tanggal lapor</dt>
                            <dd class="text-right font-medium text-foreground sm:mt-1 sm:text-left">
                                {{ $reportedAt?->format('d/m/Y H:i') ?? '—' }} WIB
                            </dd>
                        </div>
                    </dl>

                    @if (\Illuminate\Support\Facades\Route::has('admin.claims.show') && $report->claim)
                        <a
                            href="{{ route('admin.claims.show', $report->claim) }}"
                            class="mt-5 inline-flex items-center gap-1.5 text-sm font-semibold text-primary hover:text-primary/80"
                            dusk="report-claim-link"
                        >
                            <x-icon name="eye" class="h-4 w-4" />
                            Lihat detail klaim
                        </a>
                    @endif
                </div>
            </section>

            @if ($isFinished)
                <section class="overflow-hidden rounded-xl border border-border bg-card" aria-labelledby="report-follow-up-title">
                    <div class="border-b border-border px-6 py-4">
                        <h2 id="report-follow-up-title" class="text-base font-semibold">Rekam Jejak Tindak Lanjut</h2>
                        <p class="mt-1 text-sm text-muted-foreground">Hasil investigasi administrator (hanya baca).</p>
                    </div>

                    <div class="p-6">
                        <dl class="space-y-4 text-sm">
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Status penanganan</dt>
                                <dd class="mt-1">
                                    <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ \App\Support\ReportStatus::badgeClass($report->status_penanganan) }}">
                                        {{ \App\Support\ReportStatus::label($report->status_penanganan) }}
                                    </span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Tindak lanjut</dt>
                                <dd class="mt-1 whitespace-pre-line break-words leading-6 text-foreground" dusk="report-follow-up-result">
                                    {{ $report->tindak_lanjut ?: 'Belum ada tindak lanjut dari administrator.' }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </section>
            @else
                <section class="overflow-hidden rounded-xl border border-border bg-card" aria-labelledby="report-handling-title">
                    <div class="border-b border-border px-6 py-4">
                        <h2 id="report-handling-title" class="text-base font-semibold">Tindak Lanjut Administrator</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Catat hasil investigasi. Status laporan akan berubah menjadi selesai.
                        </p>
                    </div>

                    <form
                        method="POST"
                        action="{{ route('admin.reports.update', $report) }}"
                        class="p-6"
                        dusk="report-handling-form"
                    >
                        @csrf
                        @method('PATCH')

                        @if ($report->status_penanganan === \App\Support\ReportStatus::MENUNGGU)
                            <button
                                type="submit"
                                name="aksi"
                                value="proses"
                                class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-4 py-2 text-sm font-semibold text-foreground transition hover:bg-accent focus:outline-none focus:ring-2 focus:ring-primary/30"
                                dusk="report-mark-in-progress"
                            >
                                <x-icon name="clock" class="h-4 w-4" />
                                Tandai Diproses
                            </button>
                        @else
                            <div class="rounded-lg border border-[#F9A8D4] bg-[#FCE7F3] px-4 py-3 text-sm text-[#9D174D]" dusk="report-in-progress-note">
                                Laporan ini sedang diproses. Lengkapi tindak lanjut di bawah untuk menyelesaikannya.
                            </div>
                        @endif

                        <div class="mt-5">
                            <label for="tindak_lanjut" class="block text-sm font-medium text-foreground">
                                Tindak lanjut <span class="text-destructive">*</span>
                            </label>
                            <textarea
                                id="tindak_lanjut"
                                name="tindak_lanjut"
                                rows="5"
                                maxlength="255"
                                placeholder="Tuliskan hasil investigasi dan tindakan yang dilakukan..."
                                @class([
                                    'mt-2 block w-full rounded-lg border bg-white px-3 py-2 text-sm text-foreground shadow-xs focus:outline-none focus:ring-2',
                                    'border-input focus:border-primary focus:ring-primary/20' => ! $errors->has('tindak_lanjut'),
                                    'border-destructive focus:border-destructive focus:ring-destructive/20' => $errors->has('tindak_lanjut'),
                                ])
                                dusk="report-follow-up"
                            >{{ old('tindak_lanjut') }}</textarea>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Wajib diisi saat menyelesaikan atau menutup laporan. Maksimal 255 karakter (235 untuk penutupan).
                            </p>

                            @error('tindak_lanjut')
                                <p class="mt-2 text-sm font-medium text-destructive" dusk="report-follow-up-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <label class="mt-5 flex items-start gap-3 rounded-lg border border-border bg-background p-4">
                            <input
                                id="blokir_donor"
                                type="checkbox"
                                name="blokir_donor"
                                value="1"
                                @checked(old('blokir_donor'))
                                @disabled(! $donorActive)
                                class="mt-0.5 h-4 w-4 rounded border-input text-primary focus:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-50"
                                dusk="report-block-donor"
                            />
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-foreground">Blokir akun donor</span>
                                <span class="mt-0.5 block text-xs text-muted-foreground">
                                    @if ($donorActive)
                                        Akun donor akan langsung diblokir dan sesi loginnya dihapus. Alasan blokir memakai isi tindak lanjut.
                                    @else
                                        Akun donor tidak aktif atau sudah diblokir, sehingga tidak dapat diblokir lagi.
                                    @endif
                                </span>
                            </span>
                        </label>

                        <div class="mt-6 flex flex-wrap items-center justify-end gap-3 border-t border-border pt-4">
                            <button
                                type="submit"
                                name="aksi"
                                value="tutup"
                                class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-4 py-2 text-sm font-semibold text-foreground transition hover:bg-accent focus:outline-none focus:ring-2 focus:ring-primary/30"
                                dusk="report-dismiss"
                            >
                                <x-icon name="x" class="h-4 w-4" />
                                Tutup (tidak terbukti)
                            </button>

                            <button
                                type="submit"
                                name="aksi"
                                value="selesaikan"
                                class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90 focus:outline-none focus:ring-2 focus:ring-primary/30"
                                dusk="report-resolve"
                                onclick="return !document.getElementById('blokir_donor').checked || confirm('Blokir akun donor ini? Akun akan langsung diblokir dan tidak bisa masuk lagi.');"
                            >
                                <x-icon name="check" class="h-4 w-4" />
                                Selesaikan
                            </button>
                        </div>
                    </form>
                </section>
            @endif
        </div>

        <aside class="flex flex-col gap-6">
            <section class="overflow-hidden rounded-xl border border-border bg-card" aria-labelledby="report-donor-title">
                <div class="border-b border-border px-6 py-4">
                    <h2 id="report-donor-title" class="text-base font-semibold">Informasi Donor</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Pemilik postingan yang dilaporkan.</p>
                </div>

                <div class="p-6">
                    <p class="break-words text-sm font-semibold text-foreground" dusk="report-donor-name">
                        {{ $donor?->nama_usaha ?? 'Donor tidak diketahui' }}
                    </p>
                    <p class="mt-0.5 break-words text-xs text-muted-foreground">{{ $donorUser?->email ?? '—' }}</p>

                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-muted-foreground">Status akun</dt>
                            <dd>
                                @if ($donorUser?->status_akun)
                                    <x-status-badge :status="$donorUser->status_akun->value" dusk="report-donor-status" />
                                @else
                                    <span class="text-muted-foreground">—</span>
                                @endif
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-muted-foreground">Laporan terbukti sebelumnya</dt>
                            <dd class="font-semibold text-foreground" dusk="report-proven-count">{{ $provenReportCount }}</dd>
                        </div>
                    </dl>

                    @if ($provenReportCount > 0)
                        <div class="mt-4 rounded-lg border border-[#FDE047] bg-[#FEF9C3] px-4 py-3 text-xs text-[#854D0E]" dusk="report-repeat-warning">
                            Donor ini sudah memiliki {{ $provenReportCount }} laporan yang terbukti. Pertimbangkan pemblokiran akun (A2).
                        </div>
                    @endif
                </div>
            </section>

            <section class="overflow-hidden rounded-xl border border-border bg-card" aria-labelledby="report-reporter-title">
                <div class="border-b border-border px-6 py-4">
                    <h2 id="report-reporter-title" class="text-base font-semibold">Informasi Pelapor</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Penerima yang mengirim laporan.</p>
                </div>

                <div class="p-6">
                    <p class="break-words text-sm font-semibold text-foreground" dusk="report-reporter-name">
                        {{ $recipient?->nama_lembaga ?? 'Penerima tidak diketahui' }}
                    </p>
                    <p class="mt-0.5 text-xs text-muted-foreground">{{ $recipient?->jenis_lembaga ?? '—' }}</p>

                    <dl class="mt-4 space-y-3 text-sm">
                        <div>
                            <dt class="text-muted-foreground">Penanggung jawab</dt>
                            <dd class="mt-0.5 font-medium text-foreground">{{ $recipientUser?->nama ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Email</dt>
                            <dd class="mt-0.5 break-words text-foreground">{{ $recipientUser?->email ?? '—' }}</dd>
                        </div>
                    </dl>
                </div>
            </section>
        </aside>
    </div>
</x-app-layout>
