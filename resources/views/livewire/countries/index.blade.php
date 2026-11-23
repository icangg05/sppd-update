<div class="p-1 space-y-4">

  {{-- Header Halaman (title card) --}}
  <div
    class="dash-enter relative overflow-hidden rounded border border-slate-200 bg-linear-to-br from-white via-white to-primary-50/50 px-5 py-4 shadow-sm">
    {{-- Watermark institusional (tipis, hanya karakter). --}}
    <i class="fa-solid fa-earth-asia pointer-events-none absolute -right-3 -top-4 text-8xl text-primary-500/6"
      aria-hidden="true"></i>

    <div class="relative flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div class="min-w-0 leading-tight">
        <span
          class="mb-1.5 inline-flex items-center gap-1.5 rounded bg-primary-50 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-[0.15em] text-primary-700 ring-1 ring-inset ring-primary-600/15">
          <i class="fa-solid fa-plane-departure text-[9px]"></i>
          Master Luar Negeri
          <span class="ml-1 tabular-nums text-primary-600/70">· {{ number_format($countries->total(), 0, ',', '.') }}</span>
        </span>
        <h1 class="text-xl font-bold tracking-tight text-slate-800">Kelola Data Negara</h1>
        <p class="mt-1 text-xs text-slate-500">Daftar negara tujuan perjalanan dinas luar negeri</p>
      </div>

      <x-ui.button type="button" wire:click="openCreateModal" variant="primary" class="shrink-0 font-bold">
        <i class="fa-solid fa-plus text-xs"></i> Tambah Negara
      </x-ui.button>
    </div>
  </div>

  {{-- Filter --}}
  <div class="bg-white rounded border border-slate-200 shadow-sm overflow-hidden p-4">
    <div class="flex flex-col gap-3 sm:flex-row">
      <x-form.input wire:model.live.debounce.400ms="search" icon="fa-solid fa-magnifying-glass"
        loadingTarget="search" wrapperClass="flex-1 w-full"
        placeholder="Cari nama, nama lain, atau kode negara..." />

      @php $canReset = $search !== ''; @endphp
      <div class="flex items-center gap-1 w-full sm:w-auto shrink-0">
        <x-ui.button wire:click="resetFilters" type="button" variant="secondary" :disabled="! $canReset">
          <x-slot:icon><i class="fa-solid fa-rotate-right text-xs text-slate-500"></i></x-slot:icon>
          Reset
        </x-ui.button>
      </div>
    </div>
  </div>

  {{-- Tabel --}}
  <div class="dash-enter bg-white rounded border border-slate-200 shadow-sm overflow-hidden"
    wire:loading.class="opacity-60" wire:target="search">
    <div class="overflow-x-auto">
      <table class="table-stack w-full text-left whitespace-nowrap border-collapse md:[&_thead_th]:py-2.5 md:[&_tbody_td]:py-2">
        <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200">
          <tr>
            <th class="py-2.5 px-3 w-12 text-center">No.</th>
            <th class="py-2.5 px-4">Nama Negara</th>
            <th class="py-2.5 px-4 w-24 text-center">Kode</th>
            <th class="py-2.5 px-4 w-32 text-center">Jumlah Kota</th>
            <th class="py-2.5 px-4 w-28 text-center">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 text-slate-700 text-xs">
          @forelse($countries as $i => $country)
            <tr wire:key="country-{{ $country->id }}" class="transition-colors hover:bg-slate-50/50">
              <td class="stack-hide py-2.5 px-3 text-center text-slate-500 font-medium">
                {{ $countries->firstItem() + $i }}.
              </td>
              <td data-label="Nama Negara" class="py-2.5 px-4">
                <div class="font-semibold text-slate-900">{{ $country->name }}</div>
                @if ($country->aliases)
                  <div class="mt-0.5 max-w-md truncate text-[11px] text-slate-500" title="{{ $country->aliases }}">{{ $country->aliases }}</div>
                @endif
              </td>
              <td data-label="Kode" class="py-2.5 px-4 text-center font-mono text-slate-600">{{ $country->iso2 ?? '—' }}</td>
              <td data-label="Jumlah Kota" class="py-2.5 px-4 text-center font-medium">
                @if ($country->cities_count > 0)
                  <button type="button" wire:click="openCitiesModal({{ $country->id }})" wire:loading.attr="disabled"
                    wire:target="openCitiesModal({{ $country->id }})"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded border border-primary-100 bg-primary-50 px-2 py-0.5 text-[11px] font-semibold text-primary-700 transition hover:bg-primary-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/40"
                    title="Lihat kota di {{ $country->name }}">
                    <i class="fa-solid fa-eye text-[10px]" wire:loading.remove wire:target="openCitiesModal({{ $country->id }})"></i>
                    <i class="fa-solid fa-spinner fa-spin text-[10px]" wire:loading wire:target="openCitiesModal({{ $country->id }})"></i>
                    <span class="tabular-nums">{{ $country->cities_count }}</span> kota
                  </button>
                @else
                  <span class="text-slate-400">0</span>
                @endif
              </td>
              <td data-label="Aksi" class="py-2.5 px-4">
                <div class="flex items-center justify-center gap-1.5">
                  <button type="button" wire:click="openEditModal({{ $country->id }})"
                    class="inline-flex items-center justify-center rounded border border-amber-200 bg-amber-50 px-2 py-1 text-[11px] font-semibold text-amber-700 transition hover:bg-amber-100"
                    title="Edit">
                    <i class="fa-solid fa-pen-to-square text-[10px]"></i>
                  </button>
                  <button type="button" wire:click="confirmDelete({{ $country->id }})"
                    class="inline-flex items-center justify-center rounded border border-rose-200 bg-rose-50 px-2 py-1 text-[11px] font-semibold text-rose-700 transition hover:bg-rose-100"
                    title="Hapus">
                    <i class="fa-solid fa-trash-can text-[10px]"></i>
                  </button>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="5" class="py-10 text-center text-slate-500">
                <div class="flex flex-col items-center justify-center gap-1.5">
                  <i class="fa-solid fa-earth-asia text-2xl opacity-40"></i>
                  <p class="font-medium">Belum ada data negara</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if($countries->hasPages())
      <div class="px-4 py-2.5 border-t border-slate-200 bg-slate-50/50">
        {{ $countries->links() }}
      </div>
    @endif
  </div>

  {{-- Modal Daftar Kota --}}
  @include('livewire.partials.city-list-modal', [
    'ownerId' => $citiesOf?->id,
    'title' => $citiesOf ? "Kota di {$citiesOf->name}" : 'Daftar Kota',
    'description' => $citiesOf ? $citiesOf->cities->count() . ' kota terdaftar' : null,
    'names' => $citiesOf?->cities->pluck('name')->all() ?? [],
    'manageUrl' => $citiesOf ? route('master.foreign-cities.index', ['countryFilter' => $citiesOf->id]) : null,
    'manageLabel' => 'Kelola Kota',
  ])

  {{-- Modal Tambah / Edit Negara --}}
  <x-ui.modal show="$wire.showFormModal" :title="$editingId ? 'Edit Negara' : 'Tambah Negara Baru'"
    :description="$editingId ? 'Perbarui data negara' : 'Tambahkan negara tujuan baru ke master data'"
    icon="fa-solid fa-earth-asia text-primary-600" :closeable="false">
    <form wire:submit="save" class="space-y-4">
      <x-form.input name="name" label="Nama Negara" wire:model="name" required
        placeholder="Contoh: Jepang" hint="Tulis dalam Bahasa Indonesia, sesuai yang tampil di dokumen SPPD." />

      <x-form.input name="iso2" label="Kode Negara (ISO 2 huruf)" wire:model="iso2" maxlength="2"
        class="uppercase" placeholder="Contoh: JP" hint="Opsional." />

      <x-form.input name="aliases" label="Nama Lain (Kata Kunci Pencarian)" wire:model="aliases" maxlength="255"
        placeholder="Contoh: China, Cina, RRT"
        hint="Opsional, pisahkan dengan koma. Dipakai agar negara mudah dicari, tidak tampil di dokumen." />

      @if ($editingId)
        <p class="rounded border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
          <i class="fa-solid fa-circle-info"></i>
          Mengganti nama tidak mengubah SPPD yang sudah dibuat. SPPD lama tetap memakai nama sebelumnya.
        </p>
      @endif

      <div class="flex items-center justify-end gap-2 pt-1">
        <x-ui.button type="button" variant="secondary" x-on:click="$wire.showFormModal = false">Batal</x-ui.button>
        <x-ui.button type="submit">
          <span wire:loading.remove wire:target="save">
            <i class="fa-solid fa-floppy-disk"></i> {{ $editingId ? 'Simpan Perubahan' : 'Simpan' }}
          </span>
          <span wire:loading wire:target="save"><i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...</span>
        </x-ui.button>
      </div>
    </form>
  </x-ui.modal>

  {{-- Modal Konfirmasi Hapus --}}
  <x-ui.modal show="$wire.showDeleteModal" title="Konfirmasi Hapus Negara"
    description="Tindakan ini tidak dapat dibatalkan" icon="fa-solid fa-trash-can text-rose-600"
    :closeable="false">
    <div class="space-y-4"
      x-data="{
        remaining: 10,
        timer: null,
        startCountdown() {
          this.remaining = 10;
          clearInterval(this.timer);
          this.timer = setInterval(() => {
            if (this.remaining > 0) this.remaining--;
            if (this.remaining <= 0) clearInterval(this.timer);
          }, 1000);
        },
      }"
      x-on:country-delete-countdown.window="startCountdown()"
      x-init="if ($wire.showDeleteModal) startCountdown()">
      <p class="text-sm text-slate-600">
        Yakin ingin menghapus negara
        <span class="font-bold text-slate-800">{{ $deletingName ?? 'ini' }}</span>?
        Negara tidak lagi muncul sebagai pilihan di form SPPD. SPPD yang sudah dibuat tidak berubah.
      </p>

      <div class="flex items-center justify-end gap-2 pt-1">
        <x-ui.button type="button" variant="secondary" wire:click="closeDeleteModal">Tutup</x-ui.button>
        <x-ui.button type="button" variant="danger" wire:click="delete"
          x-bind:disabled="remaining > 0"
          x-bind:class="remaining > 0 ? 'opacity-50 cursor-not-allowed' : ''">
          <span x-show="remaining > 0"><i class="fa-solid fa-hourglass-half"></i> Tunggu <span x-text="remaining"></span>s</span>
          <span x-show="remaining <= 0" x-cloak>
            <span wire:loading.remove wire:target="delete"><i class="fa-solid fa-trash-can"></i> Hapus</span>
            <span wire:loading wire:target="delete"><i class="fa-solid fa-spinner fa-spin"></i> Menghapus...</span>
          </span>
        </x-ui.button>
      </div>
    </div>
  </x-ui.modal>

</div>
