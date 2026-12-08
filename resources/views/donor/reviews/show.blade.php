@php
    $isLaporan = $review->jenis_feedback === 'laporan';
    $post = $review->claim?->post;
    $recipient = $review->claim?->recipient;

    $laporanStatuses = [
        'menunggu' => ['label' => 'Menunggu Penanganan', 'class' => 'bg-[#FEF9C3] text-[#854D0E] border-[#FDE047]'],
        'diproses' => ['label' => 'Diproses', 'class' => 'bg-[#FCE7F3] text-[#9D174D] border-[#F9A8D4]'],
        'selesai' => ['label' => 'Selesai', 'class' => 'bg-[#DCFCE7] text-[#166534] border-[#86EFAC]'],
    ];

    $statusKey = (string) $review->status_penanganan;
    $status = $laporanStatuses[$statusKey] ?? null;
@endphp

<x-app-layout title="Detail Ulasan dan Laporan">
    <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8" dusk="review-detail-page">
        <a
            href="{{ route('donor.reviews.index') }}"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground transition hover:text-foreground"
            dusk="review-detail-back"
        >
            <x-icon name="arrow-left" class="h-3.5 w-3.5" />
            Kembali ke Ulasan dan Laporan
        </a>

        <div class="mb-6 mt-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span @class([
                        'inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium',
                        'bg-[#FEE2E2] text-[#B91C1C] border-[#FCA5A5]' => $isLaporan,
                        'bg-[#DCFCE7] text-[#166534] border-[#86EFAC]' => ! $isLaporan,
                    ])>
                        {{ $isLaporan ? 'Laporan' : 'Ulasan' }}
                    </span>

                    @if ($isLaporan && $status)
                        <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $status['class'] }}">
                            {{ $status['label'] }}
                        </span>
                    @endif
                </div>

                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-foreground" dusk="review-detail-title">
                    {{ $isLaporan ? 'Detail Laporan' : 'Detail Ulasan' }}
                </h1>
                <p class="mt-1.5 text-sm text-muted-foreground">
                    Dikirim pada {{ $review->created_at?->locale('id')->translatedFormat('d F Y, H:i') ?? '—' }}.
                </p>
            </div>
        </div>

        <div class="grid gap-5 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
            <div class="space-y-5">
                <section class="overflow-hidden rounded-2xl border border-border bg-card" aria-labelledby="feedback-content-title">
                    <div class="border-b border-border px-4 py-4 sm:px-6">
                        <h2 id="feedback-content-title" class="text-sm font-semibold text-foreground">
                            {{ $isLaporan ? 'Deskripsi laporan' : 'Ulasan penerima' }}
                        </h2>
                    </div>

                    <div class="px-4 py-5 sm:px-6">
                        @if (! $isLaporan && $review->rating !== null)
                            <div class="mb-4 flex items-center gap-2" dusk="review-detail-rating">
                                <div class="flex items-center gap-0.5 text-[#D97736]" aria-label="Rating {{ $review->rating }} dari 5">
                                    @for ($star = 1; $star <= 5; $star++)
                                        <x-icon
                                            name="star"
                                            @class([
                                                'h-5 w-5',
                                                'fill-current' => $star <= $review->rating,
                                                'text-muted-foreground/30' => $star > $review->rating,
                                            ])
                                        />
                                    @endfor
                                </div>
                                <span class="text-sm font-semibold text-foreground">{{ $review->rating }}/5</span>
                            </div>
                        @endif

                        <p class="whitespace-pre-line break-words text-sm leading-6 text-foreground" dusk="review-detail-comment">
                            {{ $review->komentar }}
                        </p>

                        @if ($review->foto_bukti)
                            <div class="mt-5 border-t border-border pt-4">
                                <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">Foto bukti</p>
                                <x-image-lightbox
                                    :src="asset('storage/'.$review->foto_bukti)"
                                    :alt="$isLaporan ? 'Foto bukti laporan' : 'Foto ulasan'"
                                    :dusk="'review-detail-evidence-'.$review->id"
                                />
                            </div>
                        @endif
                    </div>
                </section>

                @if ($isLaporan)
                    <section class="overflow-hidden rounded-2xl border border-border bg-card" aria-labelledby="follow-up-title">
                        <div class="border-b border-border px-4 py-4 sm:px-6">
                            <h2 id="follow-up-title" class="text-sm font-semibold text-foreground">Tindak lanjut administrator</h2>
                        </div>

                        <div class="px-4 py-5 sm:px-6">
                            <dl class="space-y-4 text-sm">
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Status penanganan</dt>
                                    <dd class="mt-1">
                                        @if ($status)
                                            <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $status['class'] }}" dusk="review-detail-status">
                                                {{ $status['label'] }}
                                            </span>
                                        @else
                                            <span class="text-muted-foreground" dusk="review-detail-status">—</span>
                                        @endif
                                    </dd>
                                </div>

                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Catatan tindak lanjut</dt>
                                    <dd class="mt-1 whitespace-pre-line break-words leading-6 text-foreground" dusk="review-detail-follow-up">
                                        {{ $review->tindak_lanjut ?: 'Belum ada tindak lanjut dari administrator.' }}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </section>
                @endif
            </div>

            <aside class="space-y-5">
                <section class="overflow-hidden rounded-2xl border border-border bg-card" aria-labelledby="food-info-title">
                    <div class="border-b border-border px-4 py-4 sm:px-6">
                        <h2 id="food-info-title" class="text-sm font-semibold text-foreground">Informasi makanan</h2>
                    </div>

                    <div class="px-4 py-5 sm:px-6">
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
                                <p class="break-words text-sm font-semibold text-foreground" dusk="review-detail-food-title">
                                    {{ $post?->judul ?? 'Postingan tidak tersedia' }}
                                </p>
                                @if ($post?->category)
                                    <p class="mt-0.5 text-xs text-muted-foreground">{{ $post->category->nama_kategori }}</p>
                                @endif
                            </div>
                        </div>

                        <dl class="mt-5 space-y-3 text-sm">
                            <div class="flex items-start justify-between gap-4">
                                <dt class="text-muted-foreground">Jumlah porsi</dt>
                                <dd class="text-right font-medium text-foreground">{{ $review->claim?->jumlah_porsi ?? '—' }}</dd>
                            </div>
                            <div class="flex items-start justify-between gap-4">
                                <dt class="text-muted-foreground">Tanggal klaim</dt>
                                <dd class="text-right font-medium text-foreground">
                                    {{ $review->claim?->tanggal_klaim?->format('d/m/Y') ?? '—' }}
                                </dd>
                            </div>
                            <div class="flex items-start justify-between gap-4">
                                <dt class="text-muted-foreground">Tanggal selesai</dt>
                                <dd class="text-right font-medium text-foreground">
                                    {{ $review->claim?->completed_at?->locale('id')->translatedFormat('d M Y, H:i') ?? '—' }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </section>

                <section class="overflow-hidden rounded-2xl border border-border bg-card" aria-labelledby="recipient-info-title">
                    <div class="border-b border-border px-4 py-4 sm:px-6">
                        <h2 id="recipient-info-title" class="text-sm font-semibold text-foreground">Informasi penerima</h2>
                    </div>

                    <div class="px-4 py-5 sm:px-6">
                        <div class="flex items-center gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-accent text-sm font-semibold text-primary" aria-hidden="true">
                                {{ str($recipient?->nama_lembaga ?? '?')->substr(0, 1)->upper() }}
                            </span>
                            <div class="min-w-0">
                                <p class="break-words text-sm font-semibold text-foreground" dusk="review-detail-recipient">
                                    {{ $recipient?->nama_lembaga ?? 'Penerima tidak diketahui' }}
                                </p>
                                @if ($recipient?->jenis_lembaga)
                                    <p class="mt-0.5 text-xs text-muted-foreground">{{ $recipient->jenis_lembaga }}</p>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>
