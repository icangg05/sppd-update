@props([
    'name' => null,
    'label' => null,
    'options' => [],
    'placeholder' => '— Pilih —',
    'searchPlaceholder' => 'Cari...',
    'required' => false,
    'disabled' => false,
    'hint' => null,
    'class' => '',
    'labelClass' => '',
    'wrapperClass' => '',
    // Mode backend: nama method Livewire (#[Renderless]) yang menerima kata kunci dan
    // mengembalikan ['options' => [...], 'more' => bool]. Opsi tidak dikirim sekaligus.
    'searchMethod' => null,
    // Label nilai terpilih saat ini (mode backend: opsinya belum tentu ada di hasil cari).
    'selectedLabel' => null,
    // Opsi bernilai kosong (mis. "— Tidak dipilih —") ditulis abu-abu seperti placeholder.
    // Tidak dipakai untuk filter "Semua …", karena di sana opsi kosong adalah pilihan nyata.
    'mutedEmpty' => false,
])

@php
    // Ambil property dari wire:model agar bisa di-entangle ke Livewire.
    // Catatan: tanpa wire:model, value() mengembalikan false (bukan null), jadi cek tipe string.
    $model = $attributes->wire('model');
    $hasWire = is_string($model->value()) && $model->value() !== '';
    $key = $name ?? ($model->value() ?? null);
    // Untuk form non-Livewire, pakai nilai awal dari old()/value agar tetap tersubmit.
    $initialValue = $hasWire ? null : old($name, $attributes->get('value'));
    // Normalisasi options menjadi list of ['value' => ..., 'label' => ..., 'description' => ..., 'keywords' => ..., 'icon' => ...].
    // `description` (opsional) baris keterangan kecil di bawah label, ikut dicocokkan saat mencari
    // (mis. program induk sebuah kegiatan DPA). Label & keterangan tampil penuh, tidak dipotong.
    // `keywords` (opsional) ikut dicocokkan saat mencari, mis. nama lain negara.
    // `icon` (opsional) kelas ikon beserta warnanya, tampil di kiri label.
    // `depth` (opsional, 0 = akar) membuat daftar digambar sebagai pohon bergaris cabang,
    // mis. unit kerja dari Department::treeOptions(). Opsi tanpa depth (mis. "Semua Instansi")
    // tampil biasa di atas pohon. Urutan opsi wajib pre-order (induk lalu turunannya).
    $normalized = collect($options)->map(function ($opt) {
        if (is_array($opt)) {
            return [
                'value' => (string) ($opt['value'] ?? ''),
                'label' => (string) ($opt['label'] ?? ''),
                'description' => (string) ($opt['description'] ?? ''),
                'keywords' => (string) ($opt['keywords'] ?? ''),
                'icon' => (string) ($opt['icon'] ?? ''),
                'depth' => isset($opt['depth']) ? max(0, (int) $opt['depth']) : null,
            ];
        }
        return ['value' => (string) $opt, 'label' => (string) $opt, 'description' => '', 'keywords' => '', 'icon' => '', 'depth' => null];
    })->values()->all();

    // Mode pohon: indeks induk (agar hasil cari tetap tampil bersama leluhurnya) dan jalur
    // induk (tooltip nilai terpilih, mis. "Dinas Kesehatan › Puskesmas Mata").
    $isTree = collect($normalized)->contains(fn ($o) => $o['depth'] !== null);
    if ($isTree) {
        $stack = [];
        foreach ($normalized as $i => $opt) {
            if ($opt['depth'] === null) {
                $stack = [];
                $normalized[$i] += ['parent' => null, 'path' => ''];
                continue;
            }
            $stack = array_slice($stack, 0, $opt['depth']);
            $normalized[$i] += [
                'parent' => $stack ? end($stack) : null,
                'path' => implode(' › ', array_map(fn ($j) => $normalized[$j]['label'], $stack)),
            ];
            $stack[] = $i;
        }
    }
@endphp

<div class="{{ $wrapperClass }}">
    @if ($label)
        <label class="mb-1.5 block text-xs font-bold tracking-wide text-slate-600 uppercase {{ $labelClass }}">
            {{ $label }}
            @if ($required) <span class="text-rose-500">*</span> @endif
        </label>
    @endif

    <div
        x-data="{
            open: false,
            search: '',
            highlighted: 0,
            dropUp: false,
            coords: { top: 0, left: 0, width: 0 },
            value: @if ($hasWire) @entangle($model) @else @js((string) $initialValue) @endif,
            options: @js($normalized),
            tree: @js($isTree),
            remote: @js($searchMethod),
            selectedText: @js((string) $selectedLabel),
            loading: false,
            more: false,
            request: 0,
            get selected() {
                return this.options.find(o => String(o.value) === String(this.value ?? ''));
            },
            get hasIcons() {
                return this.options.some(o => o.icon);
            },
            get hasDescriptions() {
                return this.options.some(o => o.description);
            },
            get selectedDescription() {
                return this.selected?.description || '';
            },
            get selectedLabel() {
                if (this.selected) return this.selected.label;
                // Mode backend: nilai terpilih bisa di luar hasil pencarian terakhir.
                return this.remote && String(this.value ?? '') !== '' ? this.selectedText : '';
            },
            hit(o, s) {
                return o.label.toLowerCase().includes(s)
                    || (o.description || '').toLowerCase().includes(s)
                    || (o.keywords || '').toLowerCase().includes(s);
            },
            get filtered() {
                if (this.remote || !this.search.trim()) return this.options;
                const s = this.search.trim().toLowerCase();
                if (!this.tree) return this.options.filter(o => this.hit(o, s));
                // Pohon: hasil cari tampil bersama leluhurnya agar letaknya di struktur tetap jelas.
                const keep = new Set();
                this.options.forEach((o, i) => {
                    if (!this.hit(o, s)) return;
                    for (let j = i; j !== null && j !== undefined && !keep.has(j); j = this.options[j].parent) keep.add(j);
                });
                return this.options.filter((o, i) => keep.has(i));
            },
            // Baris leluhur yang tampil hanya sebagai konteks hasil cari (tidak cocok sendiri).
            isContext(o) {
                const s = this.search.trim().toLowerCase();
                return this.tree && !this.remote && !!s && !this.hit(o, s);
            },
            // Opsi + garis cabang per baris (pohon). rails = kolom leluhur yang garisnya
            // menyambung ke saudara di bawah; last = anak terakhir (siku └, bukan ├).
            get rows() {
                const list = this.filtered;
                if (!this.tree) return list;
                const seen = [];
                const out = new Array(list.length);
                for (let i = list.length - 1; i >= 0; i--) {
                    const o = list[i];
                    const d = o.depth ?? -1;
                    if (d < 0) {
                        seen.length = 0;
                        out[i] = { ...o, rails: [], last: true };
                        continue;
                    }
                    const rails = [];
                    for (let c = 1; c < d; c++) if (seen[c]) rails.push(c);
                    out[i] = { ...o, rails, last: !seen[d] };
                    seen.length = d;
                    seen[d] = true;
                }
                return out;
            },
            // Posisi garis kolom ke-c (di bawah awal label tingkat c-1); selaras dengan indent().
            lineX(c) { return 18 + (c - 1) * 18; },
            indent(o) { return this.tree && o.depth !== null && o.depth !== undefined ? { paddingLeft: (12 + o.depth * 18) + 'px' } : {}; },
            treeText(o, index) {
                if (!this.tree || o.depth === null || o.depth === undefined) return '';
                // Akar sedikit lebih tebal (medium, tidak bold), tingkat 1 biasa, tingkat 2+ sedikit lebih kecil & lembut.
                const weight = o.depth === 0 ? 'font-medium' : (o.depth >= 2 ? 'text-[13px]' : '');
                if (index === this.highlighted || String(o.value) === String(this.value ?? '')) return weight;
                if (this.isContext(o)) return weight + ' text-slate-400';
                return weight + (o.depth === 0 ? ' text-slate-800' : (o.depth === 1 ? ' text-slate-700' : ' text-slate-600'));
            },
            // Tampilkan kata kunci bila item cocok lewat kata kunci saja (bukan label),
            // agar jelas mengapa muncul, mis. cari Cina → Tiongkok · China, Cina, ...
            matchedKeywords(o) {
                const s = this.search.trim().toLowerCase();
                return s && o.keywords && !o.label.toLowerCase().includes(s) && !(o.description || '').toLowerCase().includes(s) ? o.keywords : '';
            },
            position() {
                const r = this.$refs.trigger.getBoundingClientRect();
                const margin = 4;
                const panelH = (this.$refs.panel && this.$refs.panel.offsetHeight) ? this.$refs.panel.offsetHeight : 280;
                const spaceBelow = window.innerHeight - r.bottom;
                const spaceAbove = r.top;
                // Buka ke atas bila ruang bawah kurang & ruang atas lebih lega.
                this.dropUp = spaceBelow < panelH + margin && spaceAbove > spaceBelow;
                const top = this.dropUp
                    ? Math.max(margin, r.top - panelH - margin)
                    : r.bottom + margin;
                // Pohon butuh ruang untuk indentasi: panel minimal 352px, tetap di dalam layar.
                const vw = window.innerWidth;
                const width = this.tree ? Math.min(Math.max(r.width, 352), vw - margin * 2) : r.width;
                const left = this.tree ? Math.max(margin, Math.min(r.left, vw - width - margin)) : r.left;
                this.coords = { top, left, width };
            },
            // Mode backend: ambil opsi dari server; respons yang sudah usang diabaikan.
            async fetchOptions() {
                if (!this.remote) return;
                const ticket = ++this.request;
                this.loading = true;
                try {
                    const res = await this.$wire[this.remote](this.search);
                    if (ticket !== this.request) return;
                    this.options = (res && res.options) || [];
                    this.more = !!(res && res.more);
                } finally {
                    if (ticket === this.request) this.loading = false;
                }
                this.resetHighlight();
                this.$nextTick(() => this.position());
            },
            toggle() {
                if ({{ $disabled ? 'true' : 'false' }}) return;
                this.open = !this.open;
                if (this.open) {
                    this.search = '';
                    this.fetchOptions();
                    this.resetHighlight();
                    this.$nextTick(() => {
                        this.position();
                        // Jangan auto-focus di perangkat sentuh (mobile/tablet) agar
                        // keyboard tidak muncul otomatis; user fokus manual saat mengetik.
                        if (this.canAutoFocus()) {
                            this.$refs.search && this.$refs.search.focus();
                        }
                    });
                }
            },
            canAutoFocus() {
                return window.matchMedia && window.matchMedia('(pointer: fine)').matches;
            },
            resetHighlight() {
                // Default sorot ke item pertama (atau item yang sedang terpilih bila ada).
                // Pohon saat mencari: lewati baris leluhur (konteks), sorot hasil yang cocok.
                const list = this.filtered;
                const i = list.findIndex(o => String(o.value) === String(this.value ?? ''));
                if (i >= 0 && !this.isContext(list[i])) {
                    this.highlighted = i;
                    return;
                }
                const m = list.findIndex(o => !this.isContext(o));
                this.highlighted = m >= 0 ? m : 0;
            },
            move(dir) {
                const len = this.filtered.length;
                if (!len) return;
                let n = this.highlighted + dir;
                if (n < 0) n = len - 1;
                if (n >= len) n = 0;
                this.highlighted = n;
                this.$nextTick(() => this.ensureVisible());
            },
            ensureVisible() {
                const list = this.$refs.list;
                if (!list) return;
                const el = list.querySelector('[data-index=\'' + this.highlighted + '\']');
                if (el) el.scrollIntoView({ block: 'nearest' });
            },
            pick() {
                const item = this.filtered[this.highlighted] ?? this.filtered[0];
                if (item) this.choose(item.value);
            },
            onOutside(e) {
                if (!this.open) return;
                const t = e.target;
                if (this.$refs.trigger.contains(t)) return;
                if (this.$refs.panel && this.$refs.panel.contains(t)) return;
                this.open = false;
            },
            choose(val) {
                const item = this.options.find(o => String(o.value) === String(val));
                if (item) {
                    this.selectedText = item.label;
                    // Kabari induk opsi lengkap yang dipilih (mis. pratinjau di klien).
                    this.$refs.trigger.dispatchEvent(new CustomEvent('option-chosen', { detail: { ...item }, bubbles: true }));
                }
                this.value = val;
                this.open = false;
                this.search = '';
            },
        }"
        @keydown.escape.window="open = false"
        @click.window="onOutside($event)"
        @scroll.window.capture="if (open) position()"
        @resize.window="if (open) position()"
        class="relative">

        @unless ($hasWire)
            <input type="hidden" @if ($name) name="{{ $name }}" @endif x-bind:value="value">
        @endunless

        {{-- Proxy validasi native: input hidden tidak ikut constraint validation, jadi
             `required` dipasang di input tak terlihat yang mencerminkan nilai terpilih.
             Browser menahan submit & menampilkan pesan di bawah tombol. Tanpa `name`
             agar tidak ikut terkirim; validasi backend tetap berlaku. --}}
        @if ($required)
            <input type="text" tabindex="-1" aria-hidden="true" inputmode="none" autocomplete="off" required
                @if ($disabled) disabled @endif
                x-bind:value="value ?? ''"
                x-effect="$el.setCustomValidity(String(value ?? '') === '' ? 'Silakan pilih salah satu opsi.' : '')"
                class="pointer-events-none absolute inset-x-0 bottom-0 h-px w-full opacity-0">
        @endif

        <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open"
            :title="selected?.path ? selected.path + ' › ' + selected.label : null"
            @class([
                'flex w-full items-center justify-between gap-2 rounded border border-slate-300 bg-white px-3 py-2 text-sm shadow-2xs transition focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30',
                'cursor-not-allowed bg-slate-50' => $disabled,
                $class,
            ])>
            <span class="flex min-w-0 items-center gap-2">
                <i x-show="selected?.icon" :class="selected?.icon" class="shrink-0 text-xs" aria-hidden="true"></i>
                {{-- Opsi berketerangan: label & keterangan tampil penuh dua baris; selain itu satu baris terpotong. --}}
                <span class="min-w-0 text-left">
                    <span class="block"
                        :class="[selectedDescription ? 'font-medium leading-snug wrap-break-word' : 'truncate',
                            selectedLabel @if ($mutedEmpty) && String(value ?? '') !== '' @endif ? 'text-slate-800' : 'text-slate-500']"
                        x-text="selectedLabel || @js($placeholder)"></span>
                    <span x-show="selectedDescription" x-text="selectedDescription"
                        class="mt-0.5 block text-xs leading-snug text-slate-600 wrap-break-word"></span>
                </span>
            </span>
            <i class="fa-solid fa-chevron-down text-xs text-slate-500 transition-transform"
                :class="open && 'rotate-180'"></i>
        </button>

        <template x-teleport="body">
            <div x-ref="panel" x-show="open" x-cloak
                x-transition:enter="transition ease-out duration-100"
                x-transition:enter-start="opacity-0 scale-95"
                x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-75"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                :style="`position: fixed; top: ${coords.top}px; left: ${coords.left}px; width: ${coords.width}px; z-index: 9999; transform-origin: ${dropUp ? 'bottom' : 'top'};`"
                class="overflow-hidden rounded border border-slate-200 bg-white shadow-xl shadow-slate-900/10 ring-1 ring-black/5">
                <div class="border-b border-slate-100 p-2">
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5 text-[11px] text-slate-500" style="display:flex;"></i>
                        <input x-ref="search" x-model="search" type="text"
                            @input="resetHighlight(); $nextTick(() => position())"
                            @input.debounce.300ms="fetchOptions()"
                            @keydown.arrow-down.prevent="move(1)"
                            @keydown.arrow-up.prevent="move(-1)"
                            @keydown.enter.prevent="pick()"
                            @keydown.tab.prevent="move($event.shiftKey ? -1 : 1)"
                            placeholder="{{ $searchPlaceholder }}"
                            class="w-full rounded border border-slate-200 bg-slate-50 py-1.5 pl-8 pr-2 text-sm outline-none focus:border-primary-500 focus:bg-white focus:ring-2 focus:ring-primary-500/30">
                    </div>
                </div>
                {{-- Opsi berketerangan (dua baris) diberi ruang daftar lebih tinggi. --}}
                <ul x-ref="list" class="overflow-auto py-1" :class="hasDescriptions || tree ? 'max-h-80' : 'max-h-56'">
                    <template x-for="(opt, index) in rows" :key="opt.value">
                        <li @click="choose(opt.value)" @mouseenter="highlighted = index" :data-index="index"
                            class="relative cursor-pointer px-3 py-2 text-sm transition-colors"
                            :style="indent(opt)"
                            :class="(opt.description ? 'border-b border-slate-100 last:border-b-0 ' : '')
                                + (tree && opt.depth === null ? 'mb-1 border-b border-slate-100 ' : '')
                                + (index === highlighted
                                ? 'bg-primary-100 text-primary-800'
                                : (String(opt.value) === String(value ?? '') ? 'bg-primary-50 text-primary-700 ' + (tree ? 'font-medium' : 'font-semibold') : 'text-slate-700 hover:bg-primary-50'))">
                            {{-- Garis cabang pohon: rel leluhur yang masih bersambung, rel tingkat
                                 sendiri (├ bila masih ada saudara di bawah), dan siku ke label.
                                 Tinggi siku 18px = tengah baris pertama, jadi tetap pas saat label terbungkus. --}}
                            <template x-if="tree && opt.depth > 0">
                                <span aria-hidden="true">
                                    <template x-for="c in opt.rails" :key="c">
                                        <span class="pointer-events-none absolute inset-y-0 w-px bg-slate-300" :style="{ left: lineX(c) + 'px' }"></span>
                                    </template>
                                    <span x-show="!opt.last" class="pointer-events-none absolute inset-y-0 w-px bg-slate-300" :style="{ left: lineX(opt.depth) + 'px' }"></span>
                                    <span class="pointer-events-none absolute top-0 h-[18px] w-2 border-b border-l border-slate-300"
                                        :class="opt.last && 'rounded-bl'" :style="{ left: lineX(opt.depth) + 'px' }"></span>
                                </span>
                            </template>
                            {{-- Selebar ikon juga untuk opsi tanpa ikon, agar labelnya tetap sejajar. --}}
                            <span x-show="hasIcons" class="mr-2 inline-block w-3.5 text-center text-xs" aria-hidden="true"><i :class="opt.icon"></i></span>
                            <span x-text="opt.label" :class="(opt.description ? 'font-medium ' : '') + treeText(opt, index)"></span>
                            <span x-show="matchedKeywords(opt)" x-text="'· ' + matchedKeywords(opt)"
                                class="ml-1 text-xs font-normal text-slate-400"></span>
                            <span x-show="opt.description" x-text="opt.description"
                                class="mt-0.5 block text-xs font-normal leading-snug"
                                :class="index === highlighted ? 'text-primary-700' : 'text-slate-500'"></span>
                        </li>
                    </template>
                    <li x-show="filtered.length === 0 && ! loading" class="px-3 py-2 text-xs text-slate-500">
                        Tidak ada hasil.
                    </li>
                    <li x-show="loading && filtered.length === 0" class="px-3 py-2 text-xs text-slate-500">
                        <i class="fa-solid fa-circle-notch fa-spin mr-1.5 text-primary-600"></i>Mencari...
                    </li>
                </ul>
                {{-- Mode backend: hasil dibatasi, minta pengguna mempersempit kata kunci. --}}
                <p x-show="more" class="border-t border-slate-100 px-3 py-1.5 text-[11px] text-slate-500">
                    Menampilkan hasil teratas. Ketik nama atau NIP untuk mempersempit.
                </p>
            </div>
        </template>
    </div>

    @if ($hint)
        <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
    @endif

    @if ($key)
        @error($key)
            <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>
        @enderror
    @endif
</div>
