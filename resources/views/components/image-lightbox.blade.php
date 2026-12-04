@props(['src', 'alt' => 'Foto', 'dusk' => null])

<div x-data="{ lightboxOpen: false }" {{ $attributes->merge(['class' => 'mt-1']) }}>
    <button
        type="button"
        x-on:click="lightboxOpen = true"
        @if ($dusk) dusk="{{ $dusk }}" @endif
        title="Klik untuk memperbesar"
        class="block w-full cursor-zoom-in overflow-hidden rounded-lg border border-border transition hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-primary/30"
    >
        <img src="{{ $src }}" alt="{{ $alt }}" class="h-48 w-full object-cover" loading="lazy" />
    </button>

    <template x-teleport="body">
        <div
            x-show="lightboxOpen"
            x-transition.opacity
            x-on:click="lightboxOpen = false"
            x-on:keydown.escape.window="lightboxOpen = false"
            class="fixed inset-0 z-[100] flex items-center justify-center p-4 sm:p-8"
            style="z-index: 100; display: none;"
        >
            <div class="absolute inset-0 bg-black/80 backdrop-blur-sm"></div>
            <img
                src="{{ $src }}"
                alt="{{ $alt }}"
                x-on:click.stop=""
                class="relative max-h-[88vh] max-w-full cursor-zoom-out rounded-xl border border-white/10 object-contain shadow-2xl"
            />
            <button
                type="button"
                x-on:click="lightboxOpen = false"
                aria-label="Tutup pratinjau foto"
                class="absolute right-4 top-4 inline-flex h-9 w-9 items-center justify-center rounded-full bg-black/60 text-white transition hover:bg-black/80 focus:outline-none focus:ring-2 focus:ring-white/50"
            >
                <x-icon name="x" class="h-5 w-5" />
            </button>
        </div>
    </template>
</div>
