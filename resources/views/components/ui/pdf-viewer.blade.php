{{-- Penampil PDF global (modal), seperti halaman Dasar Hukum SSCASN — dipasang sekali di layout,
     berdampingan dengan x-ui.gallery. Dibuka oleh tautan ber-atribut data-pdf (file .pdf maupun PDF
     yang di-stream, mis. Cetak SPT/SPPD/kuitansi); data-caption = judul di bilah atas. Tombol
     "Buka di tab baru" tetap tersedia.

     Hanya di browser yang bisa menampilkan PDF di dalam halaman (navigator.pdfViewerEnabled) dan
     bukan HP: Chrome Android tidak bisa menampilkan PDF di iframe, jadi di HP tautannya tetap
     membuka dokumen seperti biasa (tab yang sama, tombol Kembali kembali ke aplikasi; lihat
     resources/js/app.js). Ctrl/Cmd/klik tengah juga tetap membuka tab baru.

     Judul satu baris (nama lengkap lewat hover, atau ketuk judul di layar sentuh). Tombol layar penuh
     membentangkan modal selebar & setinggi jendela (bukan mode layar penuh browser, permintaan user). --}}
<div x-data="pdfViewer()" x-show="open" x-cloak
	x-trap.inert.noscroll="open"
	@keydown.window="onKey($event)"
	x-transition:enter="transition ease-out duration-150"
	x-transition:enter-start="opacity-0"
	x-transition:enter-end="opacity-100"
	x-transition:leave="transition ease-in duration-100"
	x-transition:leave-start="opacity-100"
	x-transition:leave-end="opacity-0"
	role="dialog" aria-modal="true" :aria-label="caption"
	class="fixed inset-0 z-9990 flex items-center justify-center" :class="fullscreen ? 'p-0' : 'p-2 sm:p-4'">
	<div class="absolute inset-0 bg-slate-900/60 backdrop-blur-xs" @click="close()"></div>

	<div x-ref="card" class="relative flex h-full w-full flex-col overflow-hidden bg-white shadow-2xl"
		:class="fullscreen ? 'max-w-none' : 'max-w-6xl rounded border border-slate-200'">
		{{-- Bilah atas: judul dokumen, buka di tab baru, layar penuh, tutup --}}
		<div class="flex shrink-0 items-center gap-2 border-b border-slate-100 px-3 py-2.5 sm:gap-3 sm:px-4 sm:py-3">
			<span class="flex size-8 shrink-0 items-center justify-center rounded bg-rose-50 text-rose-600">
				<i class="fa-solid fa-file-pdf"></i>
			</span>
			<div class="min-w-0 flex-1 leading-tight">
				<h3 class="cursor-default text-sm font-bold text-slate-800" :class="titleOpen ? 'wrap-break-word' : 'truncate'"
					x-text="caption" :title="caption" @click="titleOpen = !titleOpen"></h3>
				<p class="text-[11px] text-slate-500">Dokumen PDF</p>
			</div>
			<a :href="src" target="_blank" rel="noopener"
				class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-2xs transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
				<i class="fa-solid fa-arrow-up-right-from-square text-[10px] text-slate-500"></i>
				<span class="hidden sm:inline">Buka di tab baru</span><span class="sm:hidden">Tab baru</span>
			</a>
			<button type="button" @click="toggleFullscreen()"
				:aria-label="fullscreen ? 'Keluar dari layar penuh' : 'Layar penuh'" :title="fullscreen ? 'Keluar dari layar penuh' : 'Layar penuh'"
				class="flex size-8 shrink-0 items-center justify-center rounded border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-800">
				<i class="fa-solid" :class="fullscreen ? 'fa-compress' : 'fa-expand'"></i>
			</button>
			<button type="button" @click="close()" aria-label="Tutup dokumen" title="Tutup (Esc)"
				class="flex size-8 shrink-0 items-center justify-center rounded border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-800">
				<i class="fa-solid fa-xmark"></i>
			</button>
		</div>

		{{-- Dokumen: penampil PDF bawaan browser (perbesar, cari, unduh, cetak).
		     Iframe dibuat baru tiap dokumen dibuka (x-if), bukan diganti src-nya: mengganti src iframe yang
		     sudah memuat dokumen menambah entri riwayat browser. history.back() saat penampil ditutup lalu
		     hanya memundurkan iframe, popstate halaman tak pernah datang, dan overlayHistory mengira lapisan
		     masih terbuka sehingga semua perpindahan halaman tertahan. Iframe baru (dari about:blank) tidak
		     menambah entri, dan melepasnya saat ditutup sekaligus menghentikan unduhan yang belum selesai. --}}
		<div class="relative min-h-0 flex-1 bg-slate-100">
			<template x-if="frameSrc">
				<iframe :src="frameSrc" :title="caption" class="absolute inset-0 size-full border-0"
					x-on:load="loading = false"></iframe>
			</template>
			<div x-show="loading" class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center gap-3 text-slate-500">
				<i class="fa-solid fa-circle-notch fa-spin text-2xl text-primary-600"></i>
				<span class="text-sm">Memuat dokumen…</span>
			</div>
		</div>
	</div>
</div>

@once
	<script>
		function pdfViewer() {
			return {
				open: false,
				src: '',
				frameSrc: '',
				caption: '',
				loading: false,
				loadTimer: null,
				listeners: null,
				titleOpen: false,
				// Layar penuh: modal dibentangkan selebar & setinggi jendela.
				fullscreen: false,
				init() {
					this.listeners = {
						click: (e) => this.onLinkClick(e),
						navigating: () => this.close(),
					};
					// Fase capture di window: lebih dulu daripada penangan tautan target="_blank" di app.js
					// (capture di document), yang akan membuka tab baru bila klik ini dibiarkan lewat.
					window.addEventListener('click', this.listeners.click, true);
					// Pindah halaman (wire:navigate) saat penampil terbuka: tutup dulu.
					document.addEventListener('livewire:navigating', this.listeners.navigating);
				},
				// wire:navigate mengganti seluruh body, termasuk penampil ini. Pendengar penampil lama wajib
				// dilepas: bila tertinggal, ia menangkap klik lebih dulu (dan menghentikannya) lalu membuka
				// penampil yang sudah tidak ada di halaman, sehingga klik dokumen tampak tidak berbuat apa-apa.
				destroy() {
					window.removeEventListener('click', this.listeners.click, true);
					document.removeEventListener('livewire:navigating', this.listeners.navigating);
				},
				canEmbed() {
					return navigator.pdfViewerEnabled === true && !/Android|iPhone|iPad|iPod|Mobi/i.test(navigator.userAgent);
				},
				onLinkClick(e) {
					const link = e.target.closest && e.target.closest('a[data-pdf]');
					if (!link || !link.href || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
					// Pengaman: penampil yang sudah dilepas dari halaman tidak boleh menahan klik.
					if (!this.$root.isConnected || !this.canEmbed()) return;
					e.preventDefault();
					e.stopImmediatePropagation();
					this.show(link.href, link.dataset.caption || link.textContent.replace(/\s+/g, ' ').trim() || 'Dokumen PDF');
				},
				show(href, caption) {
					this.src = href;
					this.caption = caption;
					this.titleOpen = false;
					this.loading = true;
					// Kosongkan dulu: iframe lama dilepas dan yang baru dibuat, sehingga dokumen yang sama
					// dimuat ulang (mis. tanggal cetak diganti) tanpa menambah entri riwayat.
					this.frameSrc = '';
					this.$nextTick(() => { this.frameSrc = href; });
					// Sebagian browser tidak memicu load untuk PDF: jangan biarkan pemuat berputar terus.
					clearTimeout(this.loadTimer);
					this.loadTimer = setTimeout(() => { this.loading = false; }, 8000);
					if (!this.open) {
						this.open = true;
						// Tombol Kembali menutup penampil (lihat overlayHistory di resources/js/app.js).
						window.overlayHistory?.open('pdf-viewer', { close: () => this.close() });
					}
				},
				toggleFullscreen() {
					this.fullscreen = !this.fullscreen;
				},
				close() {
					if (!this.open) return;
					this.fullscreen = false;
					this.titleOpen = false;
					this.open = false;
					this.loading = false;
					clearTimeout(this.loadTimer);
					this.frameSrc = ''; // iframe dilepas: unduhan dokumen yang belum selesai ikut berhenti
					window.overlayHistory?.release('pdf-viewer');
				},
				onKey(e) {
					if (!this.open || e.key !== 'Escape') return;
					e.preventDefault();
					// Esc saat layar penuh hanya mengecilkan kembali modal, bukan menutup dokumen.
					if (this.fullscreen) {
						this.fullscreen = false;
						return;
					}
					// Ditutup di tick berikutnya: modal di bawahnya (mis. Dokumen SPPD) yang ikut menerima Esc
					// ini masih melihat penampil di atasnya sehingga tidak ikut tertutup.
					setTimeout(() => this.close());
				},
			};
		}
	</script>
@endonce
