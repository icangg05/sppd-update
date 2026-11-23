{{--
    Pagination ringkas, dipakai bersama oleh pagination Livewire (vendor/livewire/tailwind)
    dan pagination biasa (vendor/pagination/tailwind):

        Menampilkan 176–200 dari 445 data          [←] [8] [→]   Halaman [ 8 ] dari 18

    Sengaja tanpa deretan nomor halaman (hanya panah + halaman aktif). Kolom "Halaman" bisa
    diketik lalu Enter (atau keluar dari kolom) untuk lompat; angka di luar rentang dijepit ke
    1..terakhir.

    Variabel:
    - $paginator
    - $livewire                 true = tombol wire:click, false = tautan <a href>
    - $scrollIntoViewJsSnippet  (Livewire) skrip gulir ke atas setelah pindah halaman
--}}
@php
$livewire = $livewire ?? false;
$scrollIntoViewJsSnippet = $scrollIntoViewJsSnippet ?? '';
$pageName = $paginator->getPageName();
$currentPage = $paginator->currentPage();
$lastPage = $paginator->lastPage();
$duskSuffix = $pageName == 'page' ? '' : '.' . $pageName;

// Tautan non-Livewire: URL halaman ke-n dibentuk dari templat (query string & fragment ikut terbawa).
$pagePlaceholder = 987654321;
$urlTemplate = $livewire ? null : str_replace((string) $pagePlaceholder, '__PAGE__', $paginator->url($pagePlaceholder));

// Panah berbingkai agar jelas terlihat sebagai tombol.
$arrowBase = 'inline-flex size-8 shrink-0 items-center justify-center rounded border transition';
$arrowClass = $arrowBase . ' border-slate-300 bg-white text-slate-700 shadow-2xs hover:border-primary-300 hover:bg-primary-50 hover:text-primary-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/40 active:scale-95 disabled:opacity-50';
$arrowDisabledClass = $arrowBase . ' border-slate-200 bg-slate-50 text-slate-300 cursor-not-allowed';
@endphp

<nav role="navigation" aria-label="Navigasi halaman" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
    {{-- Ringkasan (desktop) --}}
    <p class="hidden text-sm text-slate-500 sm:block">
        Menampilkan
        <span class="font-semibold tabular-nums text-slate-700">{{ number_format($paginator->firstItem() ?? 0, 0, ',', '.') }}–{{ number_format($paginator->lastItem() ?? 0, 0, ',', '.') }}</span>
        dari
        <span class="font-semibold tabular-nums text-slate-700">{{ number_format($paginator->total(), 0, ',', '.') }}</span>
        data
    </p>

    <div class="flex w-full items-center justify-between gap-4 sm:ml-auto sm:w-auto sm:justify-end">
        <div class="flex items-center gap-1">
            {{-- Halaman sebelumnya --}}
            @if ($paginator->onFirstPage())
                <span aria-disabled="true" aria-label="Halaman sebelumnya" class="{{ $arrowDisabledClass }}">
                    <i class="fa-solid fa-arrow-left text-xs" aria-hidden="true"></i>
                </span>
            @elseif ($livewire)
                <button type="button" wire:click="previousPage('{{ $pageName }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" dusk="previousPage{{ $duskSuffix }}.after" aria-label="Halaman sebelumnya" class="{{ $arrowClass }}">
                    <i class="fa-solid fa-arrow-left text-xs" aria-hidden="true"></i>
                </button>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya" class="{{ $arrowClass }}">
                    <i class="fa-solid fa-arrow-left text-xs" aria-hidden="true"></i>
                </a>
            @endif

            {{-- Halaman aktif --}}
            <span aria-current="page" class="inline-flex h-8 min-w-8 shrink-0 items-center justify-center rounded bg-primary-600 px-2 text-sm font-bold text-white tabular-nums shadow-2xs">{{ $currentPage }}</span>

            {{-- Halaman berikutnya --}}
            @if (! $paginator->hasMorePages())
                <span aria-disabled="true" aria-label="Halaman berikutnya" class="{{ $arrowDisabledClass }}">
                    <i class="fa-solid fa-arrow-right text-xs" aria-hidden="true"></i>
                </span>
            @elseif ($livewire)
                <button type="button" wire:click="nextPage('{{ $pageName }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" dusk="nextPage{{ $duskSuffix }}.after" aria-label="Halaman berikutnya" class="{{ $arrowClass }}">
                    <i class="fa-solid fa-arrow-right text-xs" aria-hidden="true"></i>
                </button>
            @else
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya" class="{{ $arrowClass }}">
                    <i class="fa-solid fa-arrow-right text-xs" aria-hidden="true"></i>
                </a>
            @endif
        </div>

        {{-- Lompat ke halaman. wire:key memuat nomor halaman agar input dibuat ulang (nilainya ikut) setiap pindah halaman. --}}
        <div
            @if ($livewire) wire:key="paginator-{{ $pageName }}-jump-{{ $currentPage }}" @endif
            x-data="{
                current: {{ $currentPage }},
                last: {{ $lastPage }},
                resolve(el) {
                    let page = parseInt(el.value, 10);
                    if (isNaN(page)) { el.value = this.current; return null; }
                    page = Math.min(Math.max(page, 1), this.last);
                    el.value = page;
                    return page === this.current ? null : page;
                },
            }"
            class="flex items-center gap-2 text-sm text-slate-500"
        >
            {{-- Label membungkus input (tanpa id): links() bisa dirender dua kali di satu halaman (tabel desktop + kartu mobile). --}}
            <label class="flex items-center gap-2">
            Halaman
            <input
                type="number"
                inputmode="numeric"
                min="1"
                max="{{ $lastPage }}"
                value="{{ $currentPage }}"
                x-on:focus="$el.select()"
                x-on:keydown.enter.prevent="$el.blur()"
                @if ($livewire)
                    x-on:change="const target = resolve($el); if (target) { $wire.gotoPage(target, '{{ $pageName }}'); {{ $scrollIntoViewJsSnippet }} }"
                @else
                    x-on:change="const target = resolve($el); if (target) { window.location.href = {{ Js::from($urlTemplate) }}.replace('__PAGE__', target); }"
                @endif
                class="h-8 w-14 rounded border border-slate-300 bg-white px-1.5 text-center text-sm font-semibold text-slate-800 tabular-nums shadow-2xs transition [appearance:textfield] focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
            >
            </label>
            <span>dari <span class="font-semibold tabular-nums text-slate-700">{{ number_format($lastPage, 0, ',', '.') }}</span></span>
        </div>
    </div>
</nav>
