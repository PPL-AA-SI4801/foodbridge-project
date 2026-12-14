@php
    $openModalOnLoad = $errors->has('alasan_penarikan');
@endphp

<x-app-layout padded title="Detail Postingan Makanan" :pending-verifications="$pendingVerifications">
    <x-flash />

    <div class="mb-6">
        <a
            href="{{ route('admin.food-posts.index') }}"
            class="inline-flex items-center gap-1 text-sm text-muted-foreground transition-colors hover:text-foreground"
        >
            <x-icon name="chevron-right" class="h-4 w-4 rotate-180" />
            Kembali ke daftar postingan
        </a>

        <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-semibold text-foreground">{{ $foodPost->judul }}</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ $foodPost->donor?->nama_usaha ?? 'Donatur tidak diketahui' }}
                    &middot;
                    {{ $foodPost->category?->nama_kategori ?? 'Tanpa kategori' }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <x-status-badge :status="$foodPost->status" dusk="post-status-badge" />

                @if ($canBeWithdrawn)
                    <button
                        type="button"
                        dusk="open-withdraw-modal"
                        data-open-withdraw-modal
                        class="inline-flex items-center gap-2 rounded-lg bg-destructive px-4 py-2 text-sm font-semibold text-destructive-foreground transition hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-destructive focus:ring-offset-2"
                    >
                        <x-icon name="triangle-alert" class="h-4 w-4" />
                        Tarik Postingan
                    </button>
                @endif
            </div>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Kolom kiri: Informasi lengkap postingan & donatur (hanya baca) --}}
        <div class="flex flex-col gap-6 lg:col-span-2">
            @if ($foodPost->isWithdrawn())
                <section class="rounded-lg border border-[#FCA5A5] bg-[#FEE2E2]/60 p-5" dusk="withdrawal-info-card">
                    <div class="flex items-start gap-3">
                        <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#FEE2E2] text-[#B91C1C]">
                            <x-icon name="triangle-alert" class="h-4 w-4" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-sm font-semibold text-[#991B1B]">Postingan Ini Telah Ditarik dari Katalog</h2>
                            <p class="mt-1.5 text-sm text-[#7F1D1D]">
                                <span class="font-medium">Alasan penarikan:</span>
                                {{ $foodPost->alasan_penarikan }}
                            </p>
                            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-[#991B1B]/90">
                                <span>Ditarik oleh: <strong class="font-semibold">{{ $foodPost->withdrawnBy?->nama ?? 'Administrator' }}</strong></span>
                                @if ($foodPost->ditarik_at)
                                    <span>Waktu penarikan: <strong class="font-semibold">{{ $foodPost->ditarik_at->format('d/m/Y H:i') }}</strong></span>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>
            @endif

            <section class="overflow-hidden rounded-lg border border-border bg-card">
                <div class="border-b border-border px-6 py-4">
                    <h2 class="text-base font-semibold">Informasi Postingan Makanan</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Data lengkap postingan yang dibagikan donatur (hanya baca).</p>
                </div>

                <div class="p-6">
                    <div class="mb-6 overflow-hidden rounded-lg border border-border bg-muted">
                        <div class="relative flex h-64 w-full items-center justify-center">
                            <x-icon name="leaf" class="h-12 w-12 text-muted-foreground/35" />
                            @if ($foodPost->foto)
                                <img
                                    src="{{ asset('storage/'.$foodPost->foto) }}"
                                    alt="{{ $foodPost->judul }}"
                                    class="absolute inset-0 h-full w-full object-cover"
                                    onerror="this.style.opacity='0'"
                                />
                            @endif
                        </div>
                    </div>

                    <dl class="grid gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Deskripsi</dt>
                            <dd class="mt-1 text-sm leading-relaxed text-foreground">{{ $foodPost->deskripsi }}</dd>
                        </div>

                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Kategori</dt>
                            <dd class="mt-1 text-sm font-medium text-foreground">{{ $foodPost->category?->nama_kategori ?? '—' }}</dd>
                        </div>

                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Porsi (Sisa / Total)</dt>
                            <dd class="mt-1 text-sm font-medium text-foreground">
                                {{ $foodPost->sisa_porsi }} dari {{ $foodPost->jumlah_porsi }} porsi
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Batas Konsumsi</dt>
                            <dd class="mt-1 text-sm font-medium text-foreground">
                                {{ $foodPost->batas_konsumsi?->format('d/m/Y H:i') ?? '—' }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Status Postingan</dt>
                            <dd class="mt-1"><x-status-badge :status="$foodPost->status" /></dd>
                        </div>

                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Lokasi Pengambilan</dt>
                            <dd class="mt-1 text-sm text-foreground">
                                @if ($foodPost->lokasi_penjemputan)
                                    <p class="font-medium">{{ $foodPost->lokasi_penjemputan }}</p>
                                @endif
                                <p class="text-muted-foreground">{{ $foodPost->alamat }}</p>
                                @if ($foodPost->lat !== null && $foodPost->lng !== null)
                                    <p class="mt-1 text-xs text-muted-foreground">
                                        Koordinat: {{ number_format((float) $foodPost->lat, 6) }}, {{ number_format((float) $foodPost->lng, 6) }}
                                    </p>
                                @endif
                            </dd>
                        </div>

                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Catatan Pengambilan / Kurir</dt>
                            <dd class="mt-1 text-sm text-foreground">{{ $foodPost->catatan_kurir ?: '—' }}</dd>
                        </div>
                    </dl>
                </div>
            </section>

            <section class="rounded-lg border border-border bg-card">
                <div class="border-b border-border px-6 py-4">
                    <h2 class="text-base font-semibold">Informasi Donatur</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Identitas pemilik postingan makanan.</p>
                </div>

                <dl class="grid gap-5 p-6 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Nama Usaha</dt>
                        <dd class="mt-1 text-sm font-medium text-foreground">{{ $foodPost->donor?->nama_usaha ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Jenis Usaha</dt>
                        <dd class="mt-1 text-sm text-foreground">{{ $foodPost->donor?->jenis_usaha ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Nama Akun</dt>
                        <dd class="mt-1 text-sm text-foreground">{{ $foodPost->donor?->user?->nama ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Kontak</dt>
                        <dd class="mt-1 text-sm text-foreground">
                            {{ $foodPost->donor?->user?->email ?? '—' }}
                            @if ($foodPost->donor?->user?->no_hp)
                                <span class="block text-xs text-muted-foreground">{{ $foodPost->donor->user->no_hp }}</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>
        </div>

        {{-- Kolom kanan: Ringkasan klaim & aksi moderasi --}}
        <aside class="flex flex-col gap-6">
            <section class="rounded-lg border border-border bg-card" dusk="claim-summary-card">
                <div class="border-b border-border px-6 py-4">
                    <h2 class="text-base font-semibold">Ringkasan Klaim</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Jumlah klaim pada postingan ini per status.</p>
                </div>

                <div class="p-6">
                    <div class="mb-4 flex items-center justify-between rounded-lg bg-muted/60 px-4 py-3">
                        <span class="text-sm font-medium text-muted-foreground">Total Klaim</span>
                        <span class="text-lg font-semibold text-foreground" dusk="claim-summary-total">{{ $claimSummary['total'] }}</span>
                    </div>

                    <dl class="divide-y divide-border text-sm">
                        <div class="flex items-center justify-between py-2.5">
                            <dt class="flex items-center gap-2">
                                <x-status-badge status="menunggu" />
                            </dt>
                            <dd class="font-semibold text-foreground" dusk="claim-summary-menunggu">{{ $claimSummary['menunggu'] }}</dd>
                        </div>

                        <div class="flex items-center justify-between py-2.5">
                            <dt class="flex items-center gap-2">
                                <x-status-badge status="disetujui" />
                            </dt>
                            <dd class="font-semibold text-foreground" dusk="claim-summary-disetujui">{{ $claimSummary['disetujui'] }}</dd>
                        </div>

                        <div class="flex items-center justify-between py-2.5">
                            <dt class="flex items-center gap-2">
                                <x-status-badge status="selesai" />
                            </dt>
                            <dd class="font-semibold text-foreground" dusk="claim-summary-selesai">{{ $claimSummary['selesai'] }}</dd>
                        </div>

                        <div class="flex items-center justify-between py-2.5">
                            <dt class="flex items-center gap-2">
                                <x-status-badge status="ditolak" />
                            </dt>
                            <dd class="font-semibold text-foreground" dusk="claim-summary-ditolak">{{ $claimSummary['ditolak'] }}</dd>
                        </div>
                    </dl>
                </div>
            </section>

            <section class="rounded-lg border border-border bg-card">
                <div class="border-b border-border px-6 py-4">
                    <h2 class="text-base font-semibold">Tindakan Moderasi</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Penarikan postingan yang melanggar ketentuan katalog.</p>
                </div>

                <div class="p-6">
                    @if ($canBeWithdrawn)
                        <p class="text-sm text-muted-foreground">
                            Menarik postingan akan menghapusnya dari katalog penerima secara otomatis dan menyimpan riwayat penarikan.
                            @if ($claimSummary['menunggu'] > 0)
                                <strong class="font-semibold text-foreground">
                                    {{ $claimSummary['menunggu'] }} klaim berstatus menunggu akan ditolak secara otomatis
                                </strong>
                                dan penerima terkait akan diberi notifikasi.
                            @endif
                        </p>

                        <button
                            type="button"
                            data-open-withdraw-modal
                            class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-destructive px-4 py-2.5 text-sm font-semibold text-destructive-foreground transition hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-destructive focus:ring-offset-2"
                        >
                            <x-icon name="triangle-alert" class="h-4 w-4" />
                            Tarik Postingan
                        </button>
                    @elseif ($foodPost->isWithdrawn())
                        <div class="rounded-md border border-border bg-muted/60 p-4 text-sm text-muted-foreground">
                            Postingan ini sudah ditarik dari katalog dan tidak dapat ditarik ulang.
                        </div>
                    @elseif ($hasApprovedClaims)
                        <div class="rounded-md border border-[#FDE047] bg-[#FEF9C3] p-4 text-sm text-[#854D0E]" dusk="withdraw-blocked-approved">
                            Postingan tidak dapat ditarik karena sudah memiliki klaim yang disetujui.
                        </div>
                    @elseif ($foodPost->isExpired())
                        <div class="rounded-md border border-border bg-muted/60 p-4 text-sm text-muted-foreground">
                            Postingan yang sudah melewati batas konsumsi atau kedaluwarsa tidak dapat ditarik.
                        </div>
                    @else
                        <div class="rounded-md border border-border bg-muted/60 p-4 text-sm text-muted-foreground">
                            Hanya postingan berstatus tersedia yang dapat ditarik dari katalog.
                        </div>
                    @endif
                </div>
            </section>
        </aside>
    </div>

    {{-- Modal Konfirmasi Penarikan Postingan --}}
    @if ($canBeWithdrawn)
        <div
            id="withdraw-post-modal"
            dusk="withdraw-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="withdraw-modal-title"
            class="{{ $openModalOnLoad ? 'flex' : 'hidden' }} fixed inset-0 z-50 items-center justify-center p-4"
        >
            <div
                class="fixed inset-0 bg-black/50 transition-opacity"
                data-close-withdraw-modal
                aria-hidden="true"
            ></div>

            <div class="relative z-10 w-full max-w-lg rounded-xl border border-border bg-card shadow-xl">
                <div class="flex items-start justify-between border-b border-border px-6 py-4">
                    <div>
                        <h3 id="withdraw-modal-title" class="text-lg font-semibold text-foreground">Konfirmasi Penarikan Postingan</h3>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Postingan "{{ $foodPost->judul }}" akan ditarik dari katalog dan tidak dapat diklaim lagi.
                        </p>
                    </div>
                    <button
                        type="button"
                        data-close-withdraw-modal
                        class="rounded-md p-1 text-muted-foreground transition hover:bg-muted hover:text-foreground"
                        aria-label="Tutup modal"
                    >
                        <x-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <form
                    method="POST"
                    action="{{ route('admin.food-posts.withdraw', $foodPost) }}"
                    novalidate
                    dusk="withdraw-form"
                    class="p-6"
                >
                    @csrf

                    @if ($claimSummary['menunggu'] > 0)
                        <div class="mb-4 rounded-md border border-[#FDE047] bg-[#FEF9C3] px-4 py-3 text-xs text-[#854D0E]">
                            Terdapat <strong>{{ $claimSummary['menunggu'] }}</strong> klaim berstatus menunggu yang akan otomatis ditolak jika postingan ini ditarik.
                        </div>
                    @endif

                    <div>
                        <label for="alasan_penarikan" class="block text-sm font-medium text-foreground">
                            Alasan Penarikan <span class="text-destructive">*</span>
                        </label>
                        <textarea
                            id="alasan_penarikan"
                            name="alasan_penarikan"
                            dusk="withdraw-reason-input"
                            rows="4"
                            maxlength="255"
                            placeholder="Jelaskan pelanggaran atau ketidaksesuaian postingan makanan ini..."
                            @class([
                                'mt-2 block w-full rounded-lg border bg-white px-3 py-2 text-sm text-foreground shadow-xs focus:outline-none focus:ring-2',
                                'border-input focus:border-primary focus:ring-primary/20' => ! $errors->has('alasan_penarikan'),
                                'border-destructive focus:border-destructive focus:ring-destructive/20' => $errors->has('alasan_penarikan'),
                            ])
                        >{{ old('alasan_penarikan') }}</textarea>
                        <p class="mt-1 text-xs text-muted-foreground">Wajib diisi, maksimal 255 karakter. Alasan akan disampaikan kepada Donor.</p>

                        @error('alasan_penarikan')
                            <p class="mt-2 text-sm font-medium text-destructive" dusk="withdraw-reason-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="mt-6 flex items-center justify-end gap-3 border-t border-border pt-4">
                        <button
                            type="button"
                            data-close-withdraw-modal
                            dusk="cancel-withdraw-button"
                            class="rounded-lg border border-border bg-white px-4 py-2 text-sm font-medium text-foreground transition hover:bg-muted"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            dusk="confirm-withdraw-button"
                            class="inline-flex items-center gap-2 rounded-lg bg-destructive px-4 py-2 text-sm font-semibold text-destructive-foreground transition hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-destructive focus:ring-offset-2"
                        >
                            <x-icon name="triangle-alert" class="h-4 w-4" />
                            Konfirmasi Tarik Postingan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const modal = document.getElementById('withdraw-post-modal');
                if (!modal) {
                    return;
                }

                const openModal = () => {
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    const textarea = document.getElementById('alasan_penarikan');
                    if (textarea) {
                        textarea.focus();
                    }
                };

                const closeModal = () => {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                };

                document.querySelectorAll('[data-open-withdraw-modal]').forEach((button) => {
                    button.addEventListener('click', openModal);
                });

                document.querySelectorAll('[data-close-withdraw-modal]').forEach((button) => {
                    button.addEventListener('click', closeModal);
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                        closeModal();
                    }
                });
            });
        </script>
    @endif
</x-app-layout>
