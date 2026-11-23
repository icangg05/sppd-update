{{-- Card: Riwayat Perjalanan Dinas. Tautan dari detail SPPD membawa #riwayat (pelaksana) atau
     #riwayat-pengikut; wire:navigate selalu menggulir ke atas, jadi kartu digulir manual setelahnya.
     scroll-mt memberi ruang untuk header yang menempel di atas. --}}
<div id="riwayat" class="dash-enter mt-6 scroll-mt-20 rounded border border-slate-200 bg-white p-6 shadow-sm"
  x-data x-init="if (location.hash.startsWith('#riwayat')) setTimeout(() => $el.scrollIntoView({ block: 'start' }))">
  <div class="mb-5 flex flex-col justify-between gap-4 border-b border-slate-100 pb-4 sm:flex-row sm:items-center">
    <div class="flex items-center gap-3">
      <div class="flex size-9 shrink-0 items-center justify-center rounded bg-primary-50 text-primary-600 ring-1 ring-primary-100">
        <i class="fa-solid fa-route"></i>
      </div>
      <div>
        <h3 class="text-sm font-bold text-slate-800">Riwayat Perjalanan Dinas</h3>
        <p class="text-xs text-slate-500">Sebagai pelaksana utama maupun pengikut.</p>
      </div>
    </div>

    <x-form.input wire:model.live.debounce.400ms="search" id="search_trip" icon="fa-solid fa-magnifying-glass"
      loadingTarget="search" wrapperClass="w-full sm:w-72"
      placeholder="Cari maksud, nomor, atau tujuan..." />
  </div>

  {{-- Tab aktif dicerminkan ke hash (#riwayat / #riwayat-pengikut) agar muat ulang halaman membuka tab yang sama.
       history.state dibawa supaya data wire:navigate (tombol kembali) tidak hilang. --}}
  <div x-data="{
      activeTab: { '#riwayat-pengikut': 'pengikut', '#riwayat': 'pelaksana' }[location.hash]
        ?? (new URLSearchParams(location.search).has('page_pengikut') ? 'pengikut' : 'pelaksana'),
      pick(tab) {
        this.activeTab = tab;
        history.replaceState(history.state, '', tab === 'pengikut' ? '#riwayat-pengikut' : '#riwayat');
      },
    }" class="space-y-4">
    {{-- Tab Buttons --}}
    <div class="flex border-b border-slate-200">
      <button type="button" @click="pick('pelaksana')"
        :class="activeTab === 'pelaksana' ? 'border-primary-500 text-primary-600' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300'"
        class="flex-1 cursor-pointer border-b-2 px-4 py-2.5 text-center text-xs font-bold uppercase tracking-wider transition-colors">
        Sebagai Pelaksana Utama ({{ $tripsAsPelaksana->total() }})
      </button>
      <button type="button" @click="pick('pengikut')"
        :class="activeTab === 'pengikut' ? 'border-primary-500 text-primary-600' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300'"
        class="flex-1 cursor-pointer border-b-2 px-4 py-2.5 text-center text-xs font-bold uppercase tracking-wider transition-colors">
        Sebagai Pengikut ({{ $tripsAsFollower->total() }})
      </button>
    </div>

    <div class="transition-opacity" wire:loading.class="opacity-60" wire:target="search,previousPage,nextPage,gotoPage">
      {{-- Tab: Pelaksana --}}
      <div x-show="activeTab === 'pelaksana'" class="space-y-3">
        @forelse ($tripsAsPelaksana as $trip)
          @include('livewire.partials.user-trip-item', ['trip' => $trip, 'showPelaksana' => false])
        @empty
          <div class="flex flex-col items-center gap-2 py-10 text-center">
            <div class="flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 ring-1 ring-slate-200">
              <i class="fa-solid fa-route"></i>
            </div>
            <p class="text-sm font-medium text-slate-500">
              {{ $search !== '' ? 'Tidak ada perjalanan sebagai pelaksana utama yang cocok dengan pencarian.' : 'Belum ada perjalanan sebagai pelaksana utama.' }}
            </p>
          </div>
        @endforelse

        @if ($tripsAsPelaksana->hasPages())
          <div class="mt-4 border-t border-slate-100 pt-3">
            {{ $tripsAsPelaksana->links(data: ['scrollTo' => '#riwayat']) }}
          </div>
        @endif
      </div>

      {{-- Tab: Pengikut --}}
      <div x-show="activeTab === 'pengikut'" class="space-y-3" style="display: none;">
        @forelse ($tripsAsFollower as $trip)
          @include('livewire.partials.user-trip-item', ['trip' => $trip, 'showPelaksana' => true])
        @empty
          <div class="flex flex-col items-center gap-2 py-10 text-center">
            <div class="flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 ring-1 ring-slate-200">
              <i class="fa-solid fa-user-group"></i>
            </div>
            <p class="text-sm font-medium text-slate-500">
              {{ $search !== '' ? 'Tidak ada perjalanan sebagai pengikut yang cocok dengan pencarian.' : 'Belum ada perjalanan sebagai pengikut.' }}
            </p>
          </div>
        @endforelse

        @if ($tripsAsFollower->hasPages())
          <div class="mt-4 border-t border-slate-100 pt-3">
            {{ $tripsAsFollower->links(data: ['scrollTo' => '#riwayat']) }}
          </div>
        @endif
      </div>
    </div>
  </div>
</div>
