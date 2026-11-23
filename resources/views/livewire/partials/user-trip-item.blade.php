{{-- Satu baris riwayat perjalanan di kartu Riwayat Perjalanan Dinas (Detail Pegawai).
     $showPelaksana: tampilkan nama pelaksana utama (dipakai di tab Pengikut). --}}
<div wire:key="trip-{{ $trip->id }}-{{ $showPelaksana ? 'pengikut' : 'pelaksana' }}"
  class="group flex flex-col justify-between gap-4 rounded border border-slate-200 bg-slate-50 p-4 leading-relaxed transition-colors hover:border-primary-200 hover:bg-white sm:flex-row sm:items-center">
  <div class="space-y-1">
    <div class="flex flex-wrap items-center gap-2">
      {{-- Nomor dokumen hanya dipakai Inspektorat. --}}
      @if ($trip->showsDocumentNumber())
        <span class="font-mono text-xs font-bold text-slate-600">{{ $trip->document_number ?: 'Belum memiliki nomor seri' }}</span>
      @endif
      <x-ui.badge :status="$trip->status->value" class="rounded px-2 py-0.5 text-[9px] font-bold uppercase tracking-wider">
        {{ $trip->status->label() }}
      </x-ui.badge>
      @if ($showPelaksana)
        <span class="rounded border border-indigo-100 bg-indigo-50 px-2 py-0.5 text-[9px] font-bold uppercase tracking-wider text-indigo-700">
          Pelaksana: {{ $trip->user->name }}
        </span>
      @endif
    </div>
    <p class="text-sm font-semibold text-slate-800">{{ $trip->purpose }}</p>
    <p class="flex items-center gap-1 text-xs text-slate-500">
      <i class="fa-solid fa-location-dot text-slate-400"></i>
      @foreach ($trip->destinations as $dest)
        {{ $dest->location_label }}@if (! $loop->last) ; @endif
      @endforeach
    </p>
    <p class="text-xs text-slate-500">
      <i class="fa-regular fa-calendar mr-1 text-slate-400"></i>{{ $trip->start_date->translatedFormat('d M Y') }} s/d {{ $trip->end_date->translatedFormat('d M Y') }} ({{ $trip->duration_days }} hari)
    </p>
  </div>
  <div class="shrink-0">
    <a wire:navigate href="{{ route('sppd.show', $trip) }}" class="inline-flex items-center gap-1.5 rounded border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 shadow-2xs transition hover:border-primary-200 hover:bg-primary-50 hover:text-primary-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/40 active:scale-95">
      Detail <i class="fa-solid fa-arrow-right text-[10px] transition-transform group-hover:translate-x-0.5"></i>
    </a>
  </div>
</div>
