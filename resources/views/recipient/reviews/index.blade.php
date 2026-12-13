{{-- Halaman Ulasan dan Laporan PBI-13 (Penerima): riwayat feedback + form ulasan/laporan. --}}
<x-app-layout>
    <div
        class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8"
        x-data="{
            popup: null,
            reviewPopup(el) {
                const d = el.dataset;
                this.popup = { judul: d.judul, jenis: d.jenis, rating: d.rating, status: d.status, tanggal: d.tanggal, komentar: d.komentar, foto: d.foto, tindak: d.tindak };
                this.$dispatch('open-modal', 'review-detail-popup');
            },
        }"
    >
        <div class="mb-6">
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-primary">Penerima / Yayasan</p>
            <h1 class="mt-1.5 text-2xl font-semibold tracking-tight text-foreground">Ulasan dan Laporan</h1>
            <p class="mt-1.5 text-sm leading-6 text-muted-foreground">Beri ulasan kualitas atau laporkan makanan yang tidak layak pada klaim yang sudah selesai.</p>
        </div>

        @if (session('success'))
            <div role="status" class="mb-6 flex items-start gap-3 rounded-md border border-[#86EFAC] bg-[#DCFCE7] px-4 py-3 text-sm font-medium text-[#166534]">
                <x-icon name="clipboard-check" class="mt-0.5 h-4 w-4 shrink-0" />
                <p>{{ session('success') }}</p>
            </div>
        @endif

        @if (session('error'))
            <div role="alert" class="mb-6 flex items-start gap-3 rounded-md border border-[#FCA5A5] bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#B91C1C]">
                <x-icon name="info" class="mt-0.5 h-4 w-4 shrink-0" />
                <p>{{ session('error') }}</p>
            </div>
        @endif

        {{-- Form untuk klaim selesai yang belum memiliki feedback --}}
        @if ($focusedClaim)
            <section class="mb-6 overflow-hidden rounded-2xl border border-border bg-card" aria-labelledby="feedback-form-title">
                <div class="border-b border-border px-4 py-4 sm:px-6">
                    <h2 id="feedback-form-title" class="text-sm font-semibold text-foreground">
                        {{ $focusedClaim->post?->judul ?? 'Makanan' }}
                    </h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">Klaim selesai pada {{ $focusedClaim->completed_at?->locale('id')->translatedFormat('d F Y, H:i') ?? '-' }}.</p>

                    <nav aria-label="Pilih jenis feedback" class="mt-3 inline-flex items-center gap-1 rounded-lg border border-border bg-background p-1">
                        <a
                            href="{{ route('recipient.reviews.index', ['claim' => $focusedClaim->id, 'jenis' => 'ulasan']) }}"
                            @if ($jenis === 'ulasan') aria-current="page" @endif
                            dusk="tab-ulasan-{{ $focusedClaim->id }}"
                            @class([
                                'rounded-md px-3 py-1.5 text-xs font-semibold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                'bg-primary text-primary-foreground' => $jenis === 'ulasan',
                                'text-muted-foreground hover:bg-accent hover:text-foreground' => $jenis !== 'ulasan',
                            ])
                        >
                            Beri Ulasan
                        </a>
                        <a
                            href="{{ route('recipient.reviews.index', ['claim' => $focusedClaim->id, 'jenis' => 'laporan']) }}"
                            @if ($jenis === 'laporan') aria-current="page" @endif
                            dusk="tab-laporan-{{ $focusedClaim->id }}"
                            @class([
                                'rounded-md px-3 py-1.5 text-xs font-semibold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                'bg-primary text-primary-foreground' => $jenis === 'laporan',
                                'text-muted-foreground hover:bg-accent hover:text-foreground' => $jenis !== 'laporan',
                            ])
                        >
                            Laporkan
                        </a>
                    </nav>
                </div>

                <div class="px-4 py-4 sm:px-6">
                    @if ($jenis === 'laporan')
                        <form
                            method="POST"
                            action="{{ route('recipient.reviews.laporan.store', $focusedClaim) }}"
                            enctype="multipart/form-data"
                            dusk="laporan-form-{{ $focusedClaim->id }}"
                        >
                            @csrf

                            <div>
                                <label for="laporan-komentar-{{ $focusedClaim->id }}" class="block text-xs font-semibold text-foreground">
                                    Deskripsi makanan tidak layak <span class="text-[#B91C1C]">*</span>
                                </label>
                                <textarea
                                    id="laporan-komentar-{{ $focusedClaim->id }}"
                                    name="komentar"
                                    rows="4"
                                    dusk="laporan-komentar-{{ $focusedClaim->id }}"
                                    placeholder="Jelaskan kondisi makanan yang tidak layak."
                                    class="mt-1 block w-full rounded-lg border @error('komentar') border-[#EF4444] @else border-input @enderror bg-background px-3 py-2 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                >{{ old('komentar') }}</textarea>
                                @error('komentar')
                                    <p class="mt-1 text-xs text-[#DC2626]">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="mt-4">
                                <label for="laporan-foto-{{ $focusedClaim->id }}" class="block text-xs font-semibold text-foreground">
                                    Foto bukti <span class="text-[#B91C1C]">*</span>
                                </label>
                                <input
                                    type="file"
                                    id="laporan-foto-{{ $focusedClaim->id }}"
                                    name="foto_bukti"
                                    accept="image/png,image/jpeg,image/jpg,image/webp"
                                    dusk="laporan-foto-{{ $focusedClaim->id }}"
                                    class="mt-1 block w-full cursor-pointer rounded-lg border border-dashed border-input bg-background px-3 py-2 text-xs text-muted-foreground file:mr-3 file:cursor-pointer file:rounded-md file:border-0 file:bg-primary file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-primary-foreground"
                                />
                                <p class="mt-0.5 text-[11px] text-muted-foreground">Format JPG, JPEG, PNG, atau WEBP, ukuran maksimal 2 MB.</p>
                                @error('foto_bukti')
                                    <p class="mt-1 text-xs text-[#DC2626]">{{ $message }}</p>
                                @enderror
                            </div>

                            <x-button type="submit" size="sm" class="mt-4" dusk="laporan-submit-{{ $focusedClaim->id }}">
                                <x-slot:icon>
                                    <x-icon name="triangle-alert" />
                                </x-slot:icon>
                                Kirim Laporan
                            </x-button>
                        </form>
                    @else
                        <form
                            method="POST"
                            action="{{ route('recipient.reviews.ulasan.store', $focusedClaim) }}"
                            enctype="multipart/form-data"
                            dusk="ulasan-form-{{ $focusedClaim->id }}"
                        >
                            @csrf

                            <div>
                                <label for="ulasan-rating-{{ $focusedClaim->id }}" class="block text-xs font-semibold text-foreground">
                                    Rating <span class="text-[#B91C1C]">*</span>
                                </label>
                                <select
                                    id="ulasan-rating-{{ $focusedClaim->id }}"
                                    name="rating"
                                    dusk="ulasan-rating-{{ $focusedClaim->id }}"
                                    class="mt-1 block h-10 w-full rounded-lg border @error('rating') border-[#EF4444] @else border-input @enderror bg-background px-3 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 sm:max-w-56"
                                >
                                    <option value="">Pilih rating 1–5</option>
                                    @for ($i = 1; $i <= 5; $i++)
                                        <option value="{{ $i }}" @selected(old('rating') == $i)>{{ $i }}</option>
                                    @endfor
                                </select>
                                @error('rating')
                                    <p class="mt-1 text-xs text-[#DC2626]">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="mt-4">
                                <label for="ulasan-komentar-{{ $focusedClaim->id }}" class="block text-xs font-semibold text-foreground">
                                    Komentar <span class="text-[#B91C1C]">*</span>
                                </label>
                                <textarea
                                    id="ulasan-komentar-{{ $focusedClaim->id }}"
                                    name="komentar"
                                    rows="4"
                                    dusk="ulasan-komentar-{{ $focusedClaim->id }}"
                                    placeholder="Bagaimana kualitas makanan yang diterima?"
                                    class="mt-1 block w-full rounded-lg border @error('komentar') border-[#EF4444] @else border-input @enderror bg-background px-3 py-2 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                >{{ old('komentar') }}</textarea>
                                @error('komentar')
                                    <p class="mt-1 text-xs text-[#DC2626]">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="mt-4">
                                <label for="ulasan-foto-{{ $focusedClaim->id }}" class="block text-xs font-semibold text-foreground">
                                    Foto (opsional)
                                </label>
                                <input
                                    type="file"
                                    id="ulasan-foto-{{ $focusedClaim->id }}"
                                    name="foto_bukti"
                                    accept="image/png,image/jpeg,image/jpg,image/webp"
                                    dusk="ulasan-foto-{{ $focusedClaim->id }}"
                                    class="mt-1 block w-full cursor-pointer rounded-lg border border-dashed border-input bg-background px-3 py-2 text-xs text-muted-foreground file:mr-3 file:cursor-pointer file:rounded-md file:border-0 file:bg-primary file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-primary-foreground"
                                />
                                <p class="mt-0.5 text-[11px] text-muted-foreground">Format JPG, JPEG, PNG, atau WEBP, ukuran maksimal 2 MB.</p>
                                @error('foto_bukti')
                                    <p class="mt-1 text-xs text-[#DC2626]">{{ $message }}</p>
                                @enderror
                            </div>

                            <x-button type="submit" size="sm" class="mt-4" dusk="ulasan-submit-{{ $focusedClaim->id }}">
                                <x-slot:icon>
                                    <x-icon name="star" />
                                </x-slot:icon>
                                Kirim Ulasan
                            </x-button>
                        </form>
                    @endif
                </div>
            </section>
        @elseif ($eligibleClaims->isNotEmpty())
            <section class="mb-6 overflow-hidden rounded-2xl border border-border bg-card" aria-labelledby="eligible-title">
                <div class="border-b border-border px-4 py-4 sm:px-6">
                    <h2 id="eligible-title" class="text-sm font-semibold text-foreground">Klaim selesai yang belum memiliki feedback</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">Pilih klaim untuk memberi ulasan atau laporan.</p>
                </div>

                <ul role="list" class="divide-y divide-border">
                    @foreach ($eligibleClaims as $eligible)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-foreground">{{ $eligible->post?->judul ?? 'Makanan' }}</p>
                                <p class="mt-0.5 text-xs text-muted-foreground">Selesai {{ $eligible->completed_at?->locale('id')->diffForHumans() ?? '' }}</p>
                            </div>

                            <div class="flex shrink-0 items-center gap-2">
                                <x-button :href="route('recipient.reviews.index', ['claim' => $eligible->id, 'jenis' => 'ulasan'])" size="sm" dusk="beri-ulasan-{{ $eligible->id }}">
                                    <x-slot:icon>
                                        <x-icon name="star" />
                                    </x-slot:icon>
                                    Beri Ulasan
                                </x-button>
                                <x-button :href="route('recipient.reviews.index', ['claim' => $eligible->id, 'jenis' => 'laporan'])" size="sm" class="btn-secondary" dusk="laporkan-{{ $eligible->id }}">
                                    <x-slot:icon>
                                        <x-icon name="triangle-alert" />
                                    </x-slot:icon>
                                    Laporkan
                                </x-button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- Riwayat feedback --}}
        <section class="overflow-hidden rounded-2xl border border-border bg-card" aria-labelledby="history-title">
            <div class="border-b border-border px-4 py-4 sm:px-6">
                <h2 id="history-title" class="text-sm font-semibold text-foreground">Riwayat ulasan dan laporan</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">Diurutkan dari yang terbaru.</p>
            </div>

            @if ($reviews->isEmpty())
                <div class="px-4 py-12 text-center sm:px-6">
                    <p class="text-sm font-semibold text-foreground">Belum ada ulasan atau laporan</p>
                    <p class="mx-auto mt-1.5 max-w-sm text-xs leading-5 text-muted-foreground">Ulasan dan laporan yang Anda kirim akan tampil di halaman ini.</p>
                </div>
            @else
                <ul role="list" class="divide-y divide-border">
                    @foreach ($reviews as $review)
                        <li class="px-4 py-4 sm:px-6" dusk="review-item-{{ $review->id }}">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $review->jenis_feedback === 'laporan' ? 'bg-[#FEE2E2] text-[#B91C1C] border-[#FCA5A5]' : 'bg-[#DCFCE7] text-[#166534] border-[#86EFAC]' }}">
                                    {{ $review->jenis_feedback === 'laporan' ? 'Laporan' : 'Ulasan' }}
                                </span>

                                @if ($review->rating !== null)
                                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                        <x-icon name="star" class="h-3.5 w-3.5" />
                                        {{ $review->rating }}/5
                                    </span>
                                @endif

                                @if ($review->status_penanganan)
                                    <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ \App\Support\ReportStatus::badgeClass($review->status_penanganan) }}">
                                        {{ \App\Support\ReportStatus::label($review->status_penanganan) }}
                                    </span>
                                @endif

                                <span class="ml-auto shrink-0 text-xs text-muted-foreground">{{ $review->created_at?->locale('id')->diffForHumans() }}</span>
                            </div>

                            <button
                                type="button"
                                dusk="review-title-{{ $review->id }}"
                                title="Lihat detail"
                                @click="reviewPopup($el)"
                                data-judul="{{ $review->claim?->post?->judul ?? 'Makanan' }}"
                                data-jenis="{{ $review->jenis_feedback === 'laporan' ? 'Laporan' : 'Ulasan' }}"
                                data-rating="{{ $review->rating ?? '' }}"
                                data-status="{{ $review->status_penanganan ? \App\Support\ReportStatus::label($review->status_penanganan) : '' }}"
                                data-tanggal="{{ $review->created_at?->locale('id')->translatedFormat('d F Y, H:i') ?? '' }}"
                                data-komentar="{{ $review->komentar }}"
                                data-foto="{{ $review->foto_bukti ? asset('storage/'.$review->foto_bukti) : '' }}"
                                data-tindak="{{ $review->tindak_lanjut ?? '' }}"
                                class="mt-1 block truncate text-left text-sm font-medium text-foreground transition-colors hover:text-primary hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            >{{ $review->claim?->post?->judul ?? 'Makanan' }}</button>
                            <p class="mt-1 break-words text-sm leading-6 text-muted-foreground">{{ $review->komentar }}</p>

                            @if ($review->foto_bukti)
                                <p class="mt-1 text-xs text-muted-foreground">Foto bukti terlampir.</p>
                            @endif

                            @if ($review->tindak_lanjut)
                                <div class="mt-3 rounded-xl border border-border bg-background px-4 py-3" dusk="review-followup-{{ $review->id }}">
                                    <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-muted-foreground">Tindak lanjut administrator</p>
                                    <p class="mt-1 break-words text-sm leading-6 text-foreground">{{ $review->tindak_lanjut }}</p>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>

                @if ($reviews->hasPages())
                    <div class="border-t border-border px-4 py-4 sm:px-6">
                        {{ $reviews->onEachSide(1)->links() }}
                    </div>
                @endif
            @endif
        </section>

        {{-- Popup detail riwayat: laporan/ulasan + foto + tanggapan admin. --}}
        <x-modal name="review-detail-popup" maxWidth="md">
            <div class="p-6" x-show="popup" dusk="review-detail-popup">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-full border border-border bg-muted px-2.5 py-0.5 text-xs font-medium text-foreground" x-text="popup?.jenis ?? ''"></span>

                    <span x-show="popup?.rating" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                        <x-icon name="star" class="h-3.5 w-3.5" />
                        <span x-text="(popup?.rating ?? '') + '/5'"></span>
                    </span>

                    <span x-show="popup?.status" class="inline-flex items-center rounded-full border border-border bg-muted px-2.5 py-0.5 text-xs font-medium text-foreground" x-text="popup?.status ?? ''"></span>

                    <span class="ml-auto shrink-0 text-xs text-muted-foreground" x-text="popup?.tanggal ?? ''"></span>
                </div>

                <h3 class="mt-2 break-words text-lg font-semibold text-foreground" x-text="popup?.judul ?? ''"></h3>

                <p class="mt-1 break-words text-sm leading-6 text-muted-foreground" x-text="popup?.komentar ?? ''"></p>

                <div class="mt-4">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-muted-foreground">Foto bukti</p>

                    <a
                        x-show="popup?.foto"
                        x-bind:href="popup?.foto ?? '#'"
                        target="_blank"
                        rel="noopener"
                        class="mt-2 block overflow-hidden rounded-xl border border-border bg-muted"
                        dusk="review-popup-photo"
                    >
                        <img
                            x-bind:src="popup?.foto ?? ''"
                            alt="Foto bukti"
                            loading="lazy"
                            class="h-64 w-full object-cover"
                        />
                    </a>

                    <p x-show="! popup?.foto" class="mt-2 text-xs text-muted-foreground">Tidak ada foto bukti.</p>
                </div>

                <div x-show="popup?.tindak" class="mt-4 rounded-xl border border-border bg-background px-4 py-3">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-muted-foreground">Tindak lanjut administrator</p>
                    <p class="mt-1 break-words text-sm leading-6 text-foreground" x-text="popup?.tindak ?? ''"></p>
                </div>

                <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <x-button
                        type="button"
                        size="sm"
                        class="btn-secondary"
                        x-data
                        x-on:click="$dispatch('close-modal', 'review-detail-popup')"
                    >
                        {{ __('Tutup') }}
                    </x-button>
                </div>
            </div>
        </x-modal>
    </div>
</x-app-layout>
