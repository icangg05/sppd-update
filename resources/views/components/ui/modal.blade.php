{{-- closeable: boleh ditutup lewat X / Esc / klik luar.
     backCloses: tombol Kembali (browser/HP) menutup modal, termasuk yang closeable=false (setara
     tombol Batal). false hanya untuk modal proses yang tidak boleh ditinggalkan: Kembali
     menggoyang card dan tetap di halaman. --}}
@props(['show', 'title', 'description' => null, 'icon' => null, 'maxWidth' => 'max-w-md', 'closeable' => true, 'backCloses' => true])

@php
	// Klik di luar card / Esc: tutup bila closeable; bila tidak, goyangkan card
	// sebagai isyarat bahwa modal harus ditutup lewat tombol.
	$outsideClick = $closeable ? ($show . ' = false') : 'shake = false; $nextTick(() => shake = true)';
@endphp
{{-- display:contents → root bukan flex/grid item, jadi tak menambah `gap` di
     container induk (mis. flex flex-col gap-4). Konten visual tetap di-teleport. --}}
<div class="contents" x-data="{
		shake: false,
		uid: Math.random().toString(36).slice(2),
		isTop() { return window.overlayHistory ? window.overlayHistory.top() === this.uid : true; },
		destroy() { window.overlayHistory?.release(this.uid); },
	}"
	{{-- Kunci scroll body selama modal terbuka. Pakai counter global agar aman
	     bila ada beberapa modal: body baru bisa discroll lagi setelah semua tutup.
	     Modal terbuka didaftarkan ke overlayHistory (resources/js/app.js): tombol Kembali
	     menutup modal, bukan pindah halaman; tumpukannya juga dipakai agar Esc hanya menutup
	     lapisan paling atas (mis. form Tambah Jabatan di atas wizard pejabat, galeri di atas modal). --}}
	x-init="
		const lock = (open) => {
			window.__modalOpenCount = Math.max(0, (window.__modalOpenCount || 0) + (open ? 1 : -1));
			document.body.style.overflow = window.__modalOpenCount > 0 ? 'hidden' : '';
		};
		const track = (open) => open
			? window.overlayHistory?.open(uid, {
				backCloses: {{ $backCloses ? 'true' : 'false' }},
				close: () => { {{ $show }} = false; },
				blocked: () => { shake = false; $nextTick(() => shake = true); },
			})
			: window.overlayHistory?.release(uid);
		// Fokus ke elemen [data-autofocus] saat modal dibuka — hanya perangkat ber-mouse;
		// di HP/tablet (pointer kasar) keyboard virtual tidak dimunculkan otomatis.
		const autofocus = () => {
			if (!window.matchMedia('(pointer: fine)').matches) return;
			setTimeout(() => $refs.panel?.querySelector('[data-autofocus]')?.focus({ preventScroll: true }), 50);
		};
		// Halaman dipulihkan lewat Kembali/Maju: modal yang tercatat terbuka di snapshot tidak dibuka ulang.
		if ({{ $show }}) {
			if (window.overlayHistory?.restoring()) { {{ $show }} = false; } else { lock(true); track(true); }
		}
		// Dibuka lagi: isi modal mulai dari atas, bukan posisi gulir terakhir.
		$watch('{{ $show }}', (open) => { lock(open); track(open); if (open) { $nextTick(() => $refs.body?.scrollTo(0, 0)); autofocus(); } });
	">
	{{-- Teleport ke body agar z-index modal bersaing global, tidak terjebak di
	     stacking context <main> (sidebar/header/card punya konteks sendiri). --}}
	<template x-teleport="body">
		<div x-show="{{ $show }}" class="fixed inset-0 z-60 overflow-y-auto" style="display: none;">
			<!-- Backdrop -->
			<div x-show="{{ $show }}"
				x-transition:enter="transition ease-out duration-200"
				x-transition:enter-start="opacity-0"
				x-transition:enter-end="opacity-100"
				x-transition:leave="transition ease-in duration-150"
				x-transition:leave-start="opacity-100"
				x-transition:leave-end="opacity-0"
				class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs"
				@click="{{ $outsideClick }}">
			</div>

			<!-- Modal Container (to center the modal) -->
			<div class="fixed inset-0 z-60 flex items-center justify-center p-4 pointer-events-none"
				@click.self="{{ $outsideClick }}">

				{{-- Tinggi maks. setinggi layar (dikurangi padding p-4), mis. saat browser di-zoom: header &
				     footer tetap terlihat, konten di tengah yang di-scroll. --}}
				<div x-show="{{ $show }}" x-ref="panel"
					x-transition:enter="transition ease-out duration-300"
					x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
					x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
					x-transition:leave="transition ease-in duration-200"
					x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
					x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
					:class="shake && 'animate-modal-shake'"
					@animationend="shake = false"
					class="flex max-h-[calc(100dvh-2rem)] w-full {{ $maxWidth }} flex-col rounded border border-slate-200 bg-white shadow-2xl overflow-hidden pointer-events-auto"
					@keydown.escape.window="if ({{ $show }} && isTop()) { {{ $outsideClick }} }">

					{{-- Header --}}
					<div class="flex shrink-0 items-center justify-between border-b border-slate-100 px-4 py-3">
						<div class="flex items-center gap-2">
							@if ($icon)
								@if (str_starts_with($icon, 'fa-'))
									<i class="{{ $icon }} text-base"></i>
								@else
									{!! $icon !!}
								@endif
							@endif
							<div>
								<h3 class="text-sm font-bold text-slate-800">{{ $title }}</h3>
								@if ($description)
									<p class="text-[11px] text-slate-500">{{ $description }}</p>
								@endif
							</div>
						</div>
						<button type="button" @click="{{ $closeable ? $show . ' = false' : '' }}"
							@if(!$closeable) style="display:none" @endif
							class="rounded border border-slate-200 bg-white p-1.5 text-slate-500 transition hover:bg-slate-50 hover:text-slate-800">
							<i class="fa-solid fa-xmark"></i>
						</button>
					</div>

					{{-- Content --}}
					<div x-ref="body" class="min-h-0 overflow-y-auto p-4">
						{{ $slot }}
					</div>

					{{-- Footer --}}
					@if (isset($footer))
						<div {{ $footer->attributes->merge(['class' => 'shrink-0 border-t border-slate-100 px-4 py-3']) }}>
							{{ $footer }}
						</div>
					@endif
				</div>
			</div>
		</div>
	</template>
</div>
