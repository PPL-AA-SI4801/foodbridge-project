@php
    $normalizedStatus = \App\Support\ClaimStatus::normalize($claim->status);
    $isPending = in_array($claim->status, \App\Support\ClaimStatus::GROUPS['menunggu'], true);
    $isCompleted = in_array($claim->status, \App\Support\ClaimStatus::GROUPS['selesai'], true);
    $post = $claim->post;
    $courier = $claim->courierDetail;
    $review = $claim->foodReview;

    $metodeLabel = match ($claim->metode_pengambilan) {
        'ambil_sendiri' => 'Ambil Sendiri',
        'kurir_online', 'kurir' => 'Kurir Online',
        null, '' => 'Belum dipilih',
        default => ucfirst(str_replace('_', ' ', (string) $claim->metode_pengambilan)),
    };

    $isReport = $review !== null && $review->jenis_feedback === 'laporan';
    $reviewPhotoUrl = $review?->foto_bukti ? \Illuminate\Support\Facades\Storage::disk('public')->url($review->foto_bukti) : null;

    $labelClasses = 'text-xs font-medium uppercase tracking-wide text-muted-foreground';
    $formatTime = fn ($value) => $value ? $value->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : '—';
@endphp

<x-app-layout padded title="Detail Klaim" :pending-verifications="$pendingVerifications">
    <x-flash />

    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <a
                href="{{ route('admin.claims.index') }}"
                class="mb-2 inline-flex items-center gap-1.5 text-sm font-medium text-muted-foreground hover:text-foreground"
            >
                <x-icon name="arrow-left" class="h-4 w-4" />
                Kembali ke Daftar Klaim
            </a>
            <h1 class="text-2xl font-semibold">Detail Klaim #{{ $claim->id }}</h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Klaim "{{ $post?->judul ?? 'makanan' }}" oleh {{ $claim->recipient?->nama_lembaga ?? 'penerima' }}.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($isPending)
                <a
                    href="{{ route('admin.claims.edit', $claim) }}"
                    dusk="edit-claim"
                    class="inline-flex items-center justify-center rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90"
                >
                    Ubah Klaim
                </a>
            @endif

            @unless ($isCompleted)
                <form
                    method="POST"
                    action="{{ route('admin.claims.destroy', $claim) }}"
                    onsubmit="return confirm('Hapus klaim ini? Sisa porsi akan dikembalikan bila klaim sudah disetujui.');"
                >
                    @csrf
                    @method('DELETE')
                    <button
                        type="submit"
                        dusk="delete-claim-detail"
                        class="inline-flex items-center justify-center rounded-lg border border-destructive/40 bg-card px-4 py-2 text-sm font-medium text-destructive transition hover:bg-destructive/5"
                    >
                        Hapus Klaim
                    </button>
                </form>
            @endunless
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Ringkasan klaim --}}
            <section class="rounded-xl border border-border bg-card p-5" aria-labelledby="ringkasan-klaim">
                <h2 id="ringkasan-klaim" class="text-base font-semibold">Ringkasan Klaim</h2>

                <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="{{ $labelClasses }}">Status</dt>
                        <dd class="mt-1"><x-status-badge :status="$normalizedStatus" /></dd>
                    </div>
                    <div>
                        <dt class="{{ $labelClasses }}">Jumlah Porsi</dt>
                        <dd class="mt-1 font-medium">{{ $claim->jumlah_porsi }} porsi</dd>
                    </div>
                    <div>
                        <dt class="{{ $labelClasses }}">Metode Pengambilan</dt>
                        <dd class="mt-1 font-medium" dusk="claim-metode">{{ $metodeLabel }}</dd>
                    </div>
                    <div>
                        <dt class="{{ $labelClasses }}">Kode Verifikasi</dt>
                        <dd class="mt-1 text-sm" dusk="claim-kode">
                            {{-- Kode hanya ditampilkan di halaman klaim Penerima (UC-09), admin cukup tahu statusnya. --}}
                            @if ($claim->kode_verifikasi)
                                <span class="font-medium">Sudah dibuat</span>
                                <span class="text-muted-foreground">(hanya terlihat oleh Penerima)</span>
                            @else
                                <span class="text-muted-foreground">Belum dibuat</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>

            {{-- Makanan & donor --}}
            <section class="rounded-xl border border-border bg-card p-5" aria-labelledby="info-makanan">
                <h2 id="info-makanan" class="text-base font-semibold">Makanan dan Donor</h2>

                <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="{{ $labelClasses }}">Makanan</dt>
                        <dd class="mt-1 font-medium">{{ $post?->judul ?? '—' }}</dd>
                        <dd class="text-sm text-muted-foreground">{{ $post?->category?->nama_kategori }}</dd>
                    </div>
                    <div>
                        <dt class="{{ $labelClasses }}">Donor</dt>
                        <dd class="mt-1 font-medium">{{ $post?->donor?->nama_usaha ?? '—' }}</dd>
                        <dd class="text-sm text-muted-foreground">{{ $post?->donor?->user?->email }}</dd>
                    </div>
                    <div>
                        <dt class="{{ $labelClasses }}">Sisa / Total Porsi Postingan</dt>
                        <dd class="mt-1 font-medium">{{ $post?->sisa_porsi ?? 0 }} / {{ $post?->jumlah_porsi ?? 0 }} porsi</dd>
                    </div>
                    <div>
                        <dt class="{{ $labelClasses }}">Batas Konsumsi</dt>
                        <dd class="mt-1 font-medium">{{ $formatTime($post?->batas_konsumsi) }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="{{ $labelClasses }}">Lokasi Pengambilan</dt>
                        <dd class="mt-1 text-sm">{{ $post?->alamat ?? '—' }}</dd>
                    </div>
                </dl>
            </section>

            {{-- Data kurir --}}
            <section class="rounded-xl border border-border bg-card p-5" aria-labelledby="data-kurir" dusk="courier-section">
                <h2 id="data-kurir" class="text-base font-semibold">Data Kurir Online</h2>

                @if ($courier)
                    <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <dt class="{{ $labelClasses }}">Platform</dt>
                            <dd class="mt-1 font-medium">{{ $courier->platform }}</dd>
                        </div>
                        <div>
                            <dt class="{{ $labelClasses }}">Nama Pengemudi</dt>
                            <dd class="mt-1 font-medium">{{ $courier->nama_pengemudi }}</dd>
                        </div>
                        <div>
                            <dt class="{{ $labelClasses }}">Nomor Kendaraan</dt>
                            <dd class="mt-1 font-medium">{{ $courier->no_kendaraan }}</dd>
                        </div>
                        <div>
                            <dt class="{{ $labelClasses }}">Kode dari Aplikasi Kurir</dt>
                            <dd class="mt-1 font-medium">{{ $courier->kode_verifikasi_kurir }}</dd>
                        </div>
                        <div>
                            <dt class="{{ $labelClasses }}">Bukti Pesanan</dt>
                            <dd class="mt-1 text-sm">
                                @if ($courier->foto_bukti_url)
                                    <a href="{{ $courier->foto_bukti_url }}" target="_blank" rel="noopener" class="font-medium text-primary hover:text-primary/80">Lihat foto</a>
                                @else
                                    <span class="text-muted-foreground">—</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="{{ $labelClasses }}">Foto Serah Terima</dt>
                            <dd class="mt-1 text-sm">
                                @if ($courier->foto_serah_terima_url)
                                    <a href="{{ $courier->foto_serah_terima_url }}" target="_blank" rel="noopener" class="font-medium text-primary hover:text-primary/80">Lihat foto</a>
                                @else
                                    <span class="text-muted-foreground">—</span>
                                @endif
                            </dd>
                        </div>
                    </dl>
                @else
                    <p class="mt-2 text-sm text-muted-foreground">Klaim ini tidak memakai kurir online atau datanya belum dilaporkan Penerima.</p>
                @endif
            </section>

            {{-- Ulasan / laporan --}}
            <section class="rounded-xl border border-border bg-card p-5" aria-labelledby="umpan-balik" dusk="review-section">
                <h2 id="umpan-balik" class="text-base font-semibold">Ulasan dan Laporan</h2>

                @if ($review)
                    <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <dt class="{{ $labelClasses }}">Jenis</dt>
                            <dd class="mt-1 font-medium">{{ $isReport ? 'Laporan makanan tidak layak' : 'Ulasan' }}</dd>
                        </div>
                        <div>
                            <dt class="{{ $labelClasses }}">Rating</dt>
                            <dd class="mt-1 font-medium">{{ $review->rating ? $review->rating.'/5' : '—' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="{{ $labelClasses }}">Komentar</dt>
                            <dd class="mt-1 text-sm">{{ $review->komentar ?: '—' }}</dd>
                        </div>
                        @if ($isReport)
                            <div>
                                <dt class="{{ $labelClasses }}">Status Penanganan</dt>
                                <dd class="mt-1 font-medium">{{ $review->status_penanganan ? ucfirst(str_replace('_', ' ', $review->status_penanganan)) : '—' }}</dd>
                            </div>
                            <div>
                                <dt class="{{ $labelClasses }}">Tindak Lanjut</dt>
                                <dd class="mt-1 text-sm">{{ $review->tindak_lanjut ?: '—' }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="{{ $labelClasses }}">Foto Bukti</dt>
                            <dd class="mt-1 text-sm">
                                @if ($reviewPhotoUrl)
                                    <a href="{{ $reviewPhotoUrl }}" target="_blank" rel="noopener" class="font-medium text-primary hover:text-primary/80">Lihat foto</a>
                                @else
                                    <span class="text-muted-foreground">—</span>
                                @endif
                            </dd>
                        </div>
                    </dl>
                @else
                    <p class="mt-2 text-sm text-muted-foreground">Penerima belum memberi ulasan atau laporan untuk klaim ini.</p>
                @endif
            </section>
        </div>

        <div class="space-y-6">
            {{-- Penerima --}}
            <section class="rounded-xl border border-border bg-card p-5" aria-labelledby="info-penerima">
                <h2 id="info-penerima" class="text-base font-semibold">Penerima</h2>
                <dl class="mt-4 space-y-3">
                    <div>
                        <dt class="{{ $labelClasses }}">Lembaga</dt>
                        <dd class="mt-1 font-medium">{{ $claim->recipient?->nama_lembaga ?? '—' }}</dd>
                        <dd class="text-sm text-muted-foreground">{{ $claim->recipient?->jenis_lembaga }}</dd>
                    </div>
                    <div>
                        <dt class="{{ $labelClasses }}">Penanggung Jawab</dt>
                        <dd class="mt-1 text-sm">{{ $claim->recipient?->user?->nama ?? '—' }}</dd>
                        <dd class="text-sm text-muted-foreground">{{ $claim->recipient?->user?->email }}</dd>
                    </div>
                </dl>
            </section>

            {{-- Riwayat waktu --}}
            <section class="rounded-xl border border-border bg-card p-5" aria-labelledby="riwayat-waktu">
                <h2 id="riwayat-waktu" class="text-base font-semibold">Riwayat Waktu</h2>
                <ol class="mt-4 space-y-3 text-sm">
                    <li>
                        <p class="{{ $labelClasses }}">Diajukan</p>
                        <p class="mt-0.5 font-medium">{{ $claim->tanggal_klaim?->format('d/m/Y') ?? '—' }}</p>
                    </li>
                    <li>
                        <p class="{{ $labelClasses }}">Disetujui</p>
                        <p class="mt-0.5 font-medium">{{ $formatTime($claim->approved_at) }}</p>
                    </li>
                    <li>
                        <p class="{{ $labelClasses }}">Serah Terima Selesai</p>
                        <p class="mt-0.5 font-medium">{{ $formatTime($claim->completed_at) }}</p>
                    </li>
                </ol>
            </section>
        </div>
    </div>
</x-app-layout>