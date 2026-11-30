<div class="flex flex-col gap-4 p-1">

	{{-- Header Halaman --}}
	<div
		class="dash-enter relative overflow-hidden rounded border border-slate-200 bg-linear-to-br from-white via-white to-primary-50/50 px-5 py-4 shadow-sm">
		{{-- Watermark institusional (tipis, hanya karakter). --}}
		<i class="fa-solid fa-file-pen pointer-events-none absolute -right-3 -top-4 text-8xl text-primary-500/6"
			aria-hidden="true"></i>

		<div class="relative flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
			<div class="min-w-0 leading-tight">
				<span
					class="mb-1.5 inline-flex items-center gap-1.5 rounded bg-primary-50 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-[0.15em] text-primary-700 ring-1 ring-inset ring-primary-600/15">
					<i class="fa-solid fa-list-ol text-[9px]"></i> Langkah 1 dari 2
				</span>
				<h1 class="text-xl font-bold tracking-tight text-slate-800">Buat SPPD Baru</h1>
				<p class="mt-1 text-xs text-slate-500">Pilih pelaksana & validasi alur pengajuan.</p>
			</div>
			<x-ui.button variant="secondary" href="{{ route('sppd.index') }}">
				<x-slot name="icon"><i class="fa-solid fa-arrow-left"></i></x-slot>
				Kembali
			</x-ui.button>
		</div>
	</div>

	{{-- Formulir Utama Tahap 1 --}}
	<form wire:submit.prevent="submit" id="form-step-1">
		<div class="rounded border border-slate-200 bg-white shadow-sm overflow-hidden">

			{{-- Sub Header Card --}}
			<div class="flex items-center justify-between border-b border-slate-100 bg-slate-50/75 px-5 py-3.5">
				<h3 class="text-xs font-bold tracking-wider text-slate-600 uppercase flex items-center gap-2">
					<span class="flex size-6 shrink-0 items-center justify-center rounded bg-primary-50 text-primary-600"><i class="fa-solid fa-paste text-[11px]"></i></span>
					Tahap 1: Pelaksana & Estimasi Alur
				</h3>
				<span
					class="flex size-6 items-center justify-center rounded-full bg-primary-600 text-xs font-bold text-white shadow-2xs">1</span>
			</div>

			{{-- Input Grid Pemilihan Pelaksana & Domain --}}
			@php
				$domainOptions = collect(\App\Enums\SppdDomain::cases())
					->map(fn($d) => ['value' => $d->value, 'label' => $d->label()])
					->all();
				$selectedPrefix = $selectedUser
					? ($selectedUser->isDprdMember() ? 'Anggota DPRD' : $selectedUser->nip)
					: null;
				$selectedUserLabel = $selectedUser
					? trim(($selectedPrefix ? $selectedPrefix . ' - ' : '') . $selectedUser->name)
					: null;
			@endphp
			<div class="p-5 grid grid-cols-1 gap-5 md:grid-cols-2">
				@if ($canPickExternal)
					{{-- Asal pelaksana, di luar dropdown (permintaan user): pegawai di luar unit kerja/OPD memakai
					     anggaran, kop surat, dan alur unit kerja pembuat. Berganti asal tidak membuka dropdown. --}}
					<div class="flex flex-wrap items-center gap-x-3 gap-y-2 md:col-span-2">
						<div role="tablist" aria-label="Asal pelaksana" class="inline-flex rounded border border-slate-200 bg-slate-50 p-0.5">
							@foreach (['unit' => ['Unit kerja saya', 'fa-building-user'], 'luar' => ['Luar unit kerja / OPD', 'fa-arrow-right-to-bracket']] as $tabKey => [$tabLabel, $tabIcon])
								<button type="button" role="tab" aria-selected="{{ $pelaksanaTab === $tabKey ? 'true' : 'false' }}"
									wire:click="setPelaksanaTab('{{ $tabKey }}')"
									class="flex cursor-pointer items-center gap-1.5 whitespace-nowrap rounded-sm px-3 py-1.5 text-xs font-bold transition-colors {{ $pelaksanaTab === $tabKey ? 'bg-white text-primary-700 shadow-2xs ring-1 ring-slate-200' : 'text-slate-500 hover:text-slate-700' }}">
									<i class="fa-solid {{ $tabIcon }} text-[11px]"></i> {{ $tabLabel }}
								</button>
							@endforeach
						</div>
						<p class="text-xs text-slate-500">
							@if ($externalTab)
								Pegawai OPD lain. Anggaran, kop surat, dan alur persetujuan mengikuti unit kerja Anda.
							@else
								Pegawai di unit kerja Anda.
							@endif
						</p>
					</div>
				@endif
				{{-- Pelaksana: dropdown dengan pencarian server-side (live) agar tidak memuat seluruh pegawai --}}
				<div>
					<label class="mb-1.5 block text-xs font-bold tracking-wide text-slate-600 uppercase">
						Pelaksana Perjalanan Dinas <span class="text-rose-500">*</span>
					</label>
					<div x-data="{
							open: false,
							dropUp: false,
							highlighted: 0,
							coords: { top: 0, left: 0, width: 0 },
							position() {
								const r = this.$refs.trigger.getBoundingClientRect();
								const margin = 4;
								const panelH = this.$refs.panel?.offsetHeight || 320;
								const spaceBelow = window.innerHeight - r.bottom;
								const spaceAbove = r.top;
								this.dropUp = spaceBelow < panelH + margin && spaceAbove > spaceBelow;
								this.coords = {
									top: this.dropUp ? Math.max(margin, r.top - panelH - margin) : r.bottom + margin,
									left: r.left,
									width: r.width,
								};
							},
							items() {
								return this.$refs.list ? Array.from(this.$refs.list.querySelectorAll('[data-opt]')) : [];
							},
							move(dir) {
								const len = this.items().length;
								if (!len) return;
								let n = this.highlighted + dir;
								if (n < 0) n = len - 1;
								if (n >= len) n = 0;
								this.highlighted = n;
								this.$nextTick(() => this.items()[this.highlighted]?.scrollIntoView({ block: 'nearest' }));
							},
							pick() {
								(this.items()[this.highlighted] || this.items()[0])?.click();
							},
							toggle() {
								this.open = !this.open;
								if (this.open) {
									this.highlighted = 0;
									this.$nextTick(() => { this.position(); this.$refs.searchUser?.focus(); });
								}
							},
							onOutside(e) {
								if (!this.open) return;
								if (this.$refs.trigger.contains(e.target)) return;
								if (this.$refs.panel?.contains(e.target)) return;
								this.open = false;
							},
						}"
						@keydown.escape.window="open = false"
						@click.window="onOutside($event)"
						@scroll.window.capture="if (open) position()"
						@resize.window="if (open) position()"
						class="relative">
						{{-- Proxy validasi native (dropdown kustom tidak punya input); backend tetap memvalidasi user_id. --}}
						<input type="text" tabindex="-1" aria-hidden="true" inputmode="none" autocomplete="off" required
							value="{{ $user_id }}"
							class="pointer-events-none absolute inset-x-0 bottom-0 h-px w-full opacity-0">
						<button type="button" x-ref="trigger" @click="toggle()"
							class="flex w-full items-center justify-between gap-2 rounded border border-slate-300 bg-white px-3 py-2 text-sm shadow-2xs transition focus:border-primary-500 focus:outline-hidden focus:ring-1 focus:ring-primary-500">
							<span class="truncate text-left {{ $selectedUserLabel ? 'text-slate-800' : 'text-slate-500' }}">
								{{ $selectedUserLabel ?? ($externalTab ? '— Cari Pegawai di Luar Unit Kerja —' : '— Pilih Pegawai yang Berangkat —') }}
							</span>
							<i class="fa-solid fa-chevron-down text-xs text-slate-500 transition-transform"
								:class="open && 'rotate-180'"></i>
						</button>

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
									<input x-ref="searchUser" type="text" wire:model.live.debounce.300ms="searchUser"
										@input="highlighted = 0"
										@keydown.arrow-down.prevent="move(1)"
										@keydown.arrow-up.prevent="move(-1)"
										@keydown.enter.prevent="pick()"
										@keydown.tab.prevent="move($event.shiftKey ? -1 : 1)"
										placeholder="{{ $externalTab ? 'Cari nama / NIP pegawai OPD lain...' : 'Cari nama / NIP pegawai...' }}"
										class="w-full rounded border border-slate-200 bg-slate-50 py-1.5 pl-8 pr-2 text-sm outline-none focus:border-primary-500 focus:bg-white focus:ring-1 focus:ring-primary-500">
								</div>
							</div>
							<ul x-ref="list" class="max-h-56 overflow-auto py-1">
								@forelse ($users as $u)
									<li wire:key="user-opt-{{ $u->id }}">
										<button type="button" data-opt wire:click="selectUser({{ $u->id }})"
											@click="open = false" @mouseenter="highlighted = {{ $loop->index }}"
											class="block w-full cursor-pointer px-3 py-2 text-left text-sm transition-colors"
											:class="highlighted === {{ $loop->index }}
												? 'bg-primary-100 text-primary-800'
												: ({{ $user_id == $u->id ? 'true' : 'false' }} ? 'bg-primary-50 font-semibold text-primary-700' : 'text-slate-700 hover:bg-primary-50')">
											@php
												$prefix = $u->isDprdMember() ? 'Anggota DPRD' : $u->nip;
												// Nama jabatan, atau label role bila jabatan belum diisi (tidak diulang bila sama dengan awalan).
												$jabatan = $u->jabatanLabel('');
											@endphp
											{{ trim(($prefix ? $prefix . ' - ' : '') . $u->name) }}
											@if ($jabatan !== '' && $jabatan !== $prefix)
												<span class="block wrap-break-word text-[11px] font-normal text-slate-600">
													{{ $jabatan }}@if ($u->isTenagaMitra() && $u->position)
														<span class="font-semibold text-amber-700">· Tenaga Mitra</span>
													@endif
												</span>
											@endif
											@if ($origin = $userOrigins[$u->id] ?? null)
												<span class="block wrap-break-word text-[11px] font-normal text-slate-500">
													<span class="font-semibold text-slate-600">{{ $origin['instansi'] }}</span>@if ($origin['unit']) › {{ $origin['unit'] }}@endif
												</span>
											@endif
										</button>
									</li>
								@empty
									<li class="px-3 py-2 text-xs text-slate-500">
										@if ($needsSearch)
												Ketik minimal {{ \App\Services\SppdParticipants::EXTERNAL_MIN_SEARCH }} huruf nama atau NIP pegawai di luar unit kerja Anda. Anggaran, kop surat, dan alur persetujuan SPPD-nya mengikuti unit kerja Anda.
											@else
												{{ trim($searchUser) !== '' ? 'Pegawai tidak ditemukan.' : 'Belum ada pegawai.' }}
											@endif
									</li>
								@endforelse
								@if ($usersHasMore)
									<li class="border-t border-slate-100 px-3 py-2 text-[11px] italic text-slate-500">
										Menampilkan 25 hasil teratas. Persempit pencarian untuk melihat yang lain.
									</li>
								@endif
							</ul>
						</div>
					</div>
					@error('user_id')
						<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>
					@enderror
					@php $selectedJabatan = $selectedUser?->jabatanLabel('') ?? ''; @endphp
					@if ($selectedJabatan !== '' && $selectedJabatan !== $selectedPrefix)
						<p class="mt-1.5 flex items-start gap-1.5 text-xs text-slate-500">
							<i class="fa-solid fa-id-badge mt-0.5 text-[10px] text-slate-400"></i>
							<span>
								Jabatan: <strong class="font-semibold text-slate-700">{{ $selectedJabatan }}</strong>
								@if ($selectedUser->isTenagaMitra() && $selectedUser->position)
									<span class="font-semibold text-amber-700">· Tenaga Mitra</span>
								@endif
							</span>
						</p>
					@endif
					@if ($pelaksanaOrigin)
						<p class="mt-1.5 flex items-start gap-1.5 text-xs text-slate-500">
							<i class="fa-solid fa-building mt-0.5 text-[10px] text-slate-400"></i>
							<span>
								Instansi: <strong class="font-semibold text-slate-700">{{ $pelaksanaOrigin['instansi'] }}</strong>
								@if ($pelaksanaOrigin['unit'])
									› {{ $pelaksanaOrigin['unit'] }}
								@endif
							</span>
						</p>
					@endif
				</div>

				<x-form.searchable-select wire:model.live="domain" name="domain" label="Domain Perjalanan" required
					:options="$domainOptions" placeholder="— Pilih Domain —" searchPlaceholder="Cari domain..." />
			</div>

			{{-- Container Pratinjau Alur Alur Dokumen --}}
			@if ($user_id)
				<div id="workflow-preview" class="border-t border-slate-100 bg-slate-50/50 p-5 animate-fadeIn">
					<div class="mb-4 flex items-center justify-between gap-3">
						<h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 flex items-center gap-2">
							<i class="fa-solid fa-diagram-project text-slate-500"></i>
							Pratinjau Alur Persetujuan Dokumen
						</h4>
						<div>
							@if ($isComplete)
								<span class="inline-flex items-center gap-1 rounded bg-emerald-50 border border-emerald-200 px-2 py-0.5 text-xs font-bold tracking-wide uppercase text-emerald-700">
									<i class="fa-solid fa-circle-check text-xs"></i> Lengkap
								</span>
							@elseif ($errorMessage !== '')
								<span class="inline-block rounded bg-red-50 border border-red-200 px-2 py-0.5 text-xs font-bold tracking-wide uppercase text-red-700">
									Tidak Lengkap
								</span>
							@else
								<span class="inline-block rounded bg-slate-50 border border-slate-200 px-2 py-0.5 text-xs font-bold tracking-wide uppercase text-slate-700 animate-pulse">
									Memeriksa...
								</span>
							@endif
						</div>
					</div>

					{{-- Alur Langkah — timeline horizontal ringkas (vertikal di mobile) --}}
					<div id="workflow-steps" class="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-0">
						@forelse ($steps as $index => $step)
							@php
								$isFound = $step['status'] === 'found';
								// Beberapa kandidat pejabat: dipilih di sini, lalu disimpan sebagai atasan.
								$isChoose = $step['status'] === 'choose';
								$nodeClass = $isFound ? 'bg-emerald-600 ring-emerald-100' : ($isChoose ? 'bg-amber-500 ring-amber-100' : 'bg-red-600 ring-red-100');
								$roleClass = $isFound ? 'text-emerald-700' : ($isChoose ? 'text-amber-700' : 'text-red-600');
								$nameClass = $isFound ? 'text-slate-800' : ($isChoose ? 'text-amber-700 italic' : 'text-red-700 italic');
								$approverName = $isChoose
									? 'Belum dipilih (' . count($step['candidates'] ?? []) . ' kandidat)'
									: $step['approver_name'];
								// Ikon edit: Kabid/Asisten dipilih ulang (chooseStep), role tunggal diganti pejabatnya.
								$editAction = $isFound ? ($editActions[$step['role']] ?? null) : null;
							@endphp

							<div class="flow-node flex min-w-0 flex-1 items-center gap-2.5 rounded-lg bg-white/70 px-2.5 py-2 ring-1 ring-slate-200/70 sm:bg-transparent sm:px-0 sm:py-0 sm:ring-0"
								style="animation-delay: {{ $index * 90 }}ms">
								<span class="relative flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white shadow-sm ring-4 {{ $nodeClass }}">
									{{ $index + 1 }}
									@if ($isFound)
										<i class="fa-solid fa-check absolute -bottom-0.5 -right-0.5 flex size-3.5 items-center justify-center rounded-full bg-white text-[7px] text-emerald-600 ring-1 ring-emerald-200"></i>
									@endif
								</span>
								<span class="min-w-0 leading-tight">
									{{-- Teks panjang turun ke baris kedua (maks. 2 baris), bukan terpotong. --}}
									{{-- Baris jabatan + ikon ganti rata bawah agar label tetap dekat ke nama; sedikit jarak supaya tombol tidak menempel. --}}
									<span class="flex items-end gap-2 {{ $editAction ? 'mb-0.5' : '' }}">
										<span class="line-clamp-2 text-[11px] font-bold uppercase tracking-wide {{ $roleClass }}">{{ $step['role_label'] }}</span>
										{{-- Pejabat terisi tapi keliru/berganti: pilih ulang atau ganti lewat wizard Lengkapi. --}}
										@if ($editAction)
											@php $editTitle = ($editAction === 'chooseStep' ? 'Pilih ' : 'Ganti ') . $step['role_label']; @endphp
											<button type="button" wire:click="{{ $editAction }}('{{ $step['role'] }}')"
												title="{{ $editTitle }}" aria-label="{{ $editTitle }}"
												{{-- Gaya ikon edit yang sama dengan tabel Data Jabatan. --}}
												class="inline-flex size-6 shrink-0 items-center justify-center rounded border border-amber-300 bg-amber-50 text-amber-700 shadow-xs transition-colors hover:border-amber-400 hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-amber-500">
												<i class="fa-solid fa-pen-to-square text-[11px]"></i>
											</button>
										@endif
									</span>
									<span class="line-clamp-2 text-sm font-semibold {{ $nameClass }}" title="{{ $approverName }}">{{ $approverName }}</span>
									{{-- Penanda tangan SPT/SPPD sudah terlihat sejak pratinjau, sebelum pengajuan. --}}
									<x-sppd.signer-badge :spt="$step['signs_spt'] ?? false" :sppd="$step['signs_sppd'] ?? false" class="mt-0.5" />
									{{-- Beberapa kandidat: dipilih per tahap, berurutan dari tahap pertama. --}}
									@if ($isChoose)
										@if ($canManagePelaksana && $step['subordinate_id'])
											<x-ui.button variant="warning" size="xs" wire:click="chooseStep('{{ $step['role'] }}')" class="mt-1">
												<x-slot:icon><i class="fa-solid fa-hand-pointer text-[9px]"></i></x-slot:icon>
												Pilih
											</x-ui.button>
										@else
											<span class="mt-1 block text-[11px] text-slate-500">
												{{ $canManagePelaksana ? 'Pilih tahap sebelumnya dulu' : 'Diatur instansi pelaksana / Super Admin' }}
											</span>
										@endif
									@endif
									{{-- Pejabat kosong dilengkapi per tahap; Sekda/Wali Kota hanya oleh Admin Setda / Super Admin. --}}
									@if ($step['status'] === 'not_found')
										@if ($completable[$step['role']] ?? false)
											<x-ui.button variant="warning" size="xs" wire:click="openOfficial('{{ $step['role'] }}')" class="mt-1">
												<x-slot:icon><i class="fa-solid fa-user-plus text-[9px]"></i></x-slot:icon>
												Lengkapi
											</x-ui.button>
										@else
											<span class="mt-1 block text-[11px] text-slate-500">
												Diatur {{ match (true) {
													in_array($step['role'], \App\Services\SppdWorkflowService::CITY_WIDE_ROLES, true) => 'Admin Sekretariat Daerah',
													array_key_exists($step['role'], \App\Services\SppdWorkflowService::EXTERNAL_STEP_ROLES) => 'Admin ' . str_replace('Kepala ', '', \App\Services\SppdWorkflowService::EXTERNAL_STEP_ROLES[$step['role']]),
													default => 'Admin instansi pelaksana',
												} }} / Super Admin
											</span>
										@endif
									@endif
								</span>
							</div>

							@if (! $loop->last)
								{{-- Konektor alur: vertikal di mobile, horizontal + chevron di desktop --}}
								<div class="flex shrink-0 items-center sm:px-1.5" aria-hidden="true">
									<span class="ml-3.5 h-4 w-0.5 rounded bg-slate-200 sm:hidden"></span>
									<span class="hidden h-0.5 w-6 rounded bg-slate-200 sm:block"></span>
									<i class="fa-solid fa-chevron-right hidden text-[10px] text-slate-300 sm:-ml-1 sm:block"></i>
								</div>
							@endif
						@empty
							@if ($errorMessage === '')
								<div class="w-full py-6 text-center text-sm font-medium text-slate-500 italic">
									<i class="fa-solid fa-circle-notch fa-spin mr-2 text-primary-600"></i>Memvalidasi alur instansi...
								</div>
							@else
								{{-- Belum ada langkah yang bisa ditampilkan: alur belum dibuat. --}}
								<x-ui.alert class="w-full" variant="danger" icon="fa-link-slash" title="Alur persetujuan belum tersedia">
									@if ($errorMessageRole !== '')
										{{ $errorMessage }} <span class="whitespace-nowrap">(Role: <strong class="font-semibold">{{ $errorMessageRole }}</strong>)</span>
									@else
										{!! $errorMessage !!}
									@endif
								</x-ui.alert>
							@endif
						@endforelse
					</div>

					{{-- Pesan Kesalahan / Validasi Alur Instansi — hanya bila ada langkah yang
					     tampil (kasus tanpa langkah pesannya sudah menyatu di kartu empty-state). --}}
					@if ($errorMessage !== '' && count($steps) > 0)
						@php
							$alertTitle = match (true) {
								collect($steps)->contains('status', 'not_found') => 'Pejabat alur belum lengkap',
								collect($steps)->contains('status', 'choose') => 'Pejabat alur belum dipilih',
								default => 'Data dokumen belum lengkap',
							};
						@endphp
						<x-ui.alert id="workflow-error-msg" class="mt-4.5" variant="danger" :title="$alertTitle">
							@if ($errorMessageRole !== '')
								{{ $errorMessage }} <span class="whitespace-nowrap">(Role Pelaksana: <strong class="font-semibold">{{ $errorMessageRole }}</strong>)</span>
							@else
								{!! $errorMessage !!}
							@endif
						</x-ui.alert>
					@endif

					{{-- SPPD aktif pelaksana tidak menghalangi pengajuan baru: hanya acuan agar tanggal
					     perjalanan di Tahap 2 tidak bentrok (tidak tampil untuk Inspektorat). --}}
					@if ($activeTrips->isNotEmpty())
						<x-ui.alert id="active-trips" class="mt-4.5" variant="info" icon="fa-calendar-days"
							:title="$selectedUser->name . ' memiliki ' . $activeTrips->count() . ' SPPD aktif'">
							<p>Pengajuan baru tetap bisa dibuat selama tanggalnya tidak bentrok dengan perjalanan berikut:</p>
							<ul class="mt-1.5 space-y-1">
								@foreach ($activeTrips as $trip)
									<li class="flex flex-wrap items-baseline gap-x-1.5">
										<span class="font-semibold tabular-nums">{{ $trip->periodLabel() }}</span>
										<span>· {{ $trip->domain?->shortLabel() }} · {{ $trip->instansiName() }}</span>
										<x-ui.badge :color="$trip->status->color()">{{ $trip->status->label() }}</x-ui.badge>
									</li>
								@endforeach
							</ul>
						</x-ui.alert>
					@endif

					{{-- Tombol Lanjutkan --}}
					<div class="mt-6 pt-4 border-t border-slate-200 flex justify-center">
						<x-ui.button variant="primary" type="submit" :disabled="!$isComplete" class="px-8">
							Lanjut Isi Detail SPPD
							<i class="fa-solid fa-arrow-right ml-1 text-xs"></i>
						</x-ui.button>
					</div>
				</div>
			@endif

		</div>
	</form>

	{{-- Wizard Lengkapi / Ganti Pejabat — dibuka per tahap lewat tombol Lengkapi (tahap kosong)
	     atau ikon edit (tahap terisi) di node alur. --}}
	@include('livewire.partials.official-wizard', ['pelaksanaId' => $selectedUser?->id])

	{{-- Modal Pilih Pejabat tahap — pilihan disimpan sebagai atasan langsung bawahan tahap itu
	     (pelaksana, atau pejabat tahap sebelumnya), jadi pengajuan berikutnya tidak perlu memilih lagi. --}}
	<x-ui.modal show="$wire.showSupervisorModal" :title="$supervisorModal['title'] ?? 'Pilih pejabat'"
		icon="fa-solid fa-user-tie text-amber-600" maxWidth="max-w-2xl">
		@if ($supervisorModal)
			<div class="space-y-4">
				<p class="text-sm text-slate-600">{{ $supervisorModal['intro'] }}</p>

				<x-form.input wire:model.live.debounce.300ms="supervisorSearch" icon="fa-solid fa-magnifying-glass"
					loadingTarget="supervisorSearch" placeholder="Cari nama / NIP pejabat..." data-autofocus />

				<ul class="max-h-[45vh] divide-y divide-slate-100 overflow-y-auto rounded border border-slate-200">
					@forelse ($supervisorModal['candidates'] as $row)
						@php $selected = $row['id'] === $supervisorChoiceId; @endphp
						{{-- Nama & keterangan selalu tampil penuh (dibungkus ke baris berikutnya, tidak dipotong). --}}
						<li wire:key="supervisor-candidate-{{ $row['id'] }}" class="flex items-center gap-3 px-3 py-2 {{ $selected ? 'bg-primary-50' : '' }}">
							<div class="min-w-0 flex-1 leading-tight">
								<p class="text-sm font-semibold text-slate-800 wrap-break-word">{{ $row['name'] }}</p>
								<p class="mt-0.5 text-[11px] text-slate-500 wrap-break-word">
									{{-- Nama jabatan lebih jelas dari role (role sudah tampil di judul); role bila jabatan kosong. --}}
									{{ collect([($row['position'] ?? null) ?: ($row['role_label'] ?? null), $row['unit'] ?? null])->filter()->implode(' · ') }}
								</p>
							</div>
							<x-ui.button :variant="$selected ? 'primary' : 'secondary'" class="shrink-0 px-2.5 py-1 text-xs"
								wire:click="pickSupervisor({{ $row['id'] }})">
								@if ($selected)<i class="fa-solid fa-check text-[10px]"></i> Dipilih @else Pilih @endif
							</x-ui.button>
						</li>
					@empty
						<li class="px-3 py-3 text-xs italic text-slate-500">
							{{ trim($supervisorSearch) !== '' ? 'Pejabat tidak ditemukan. Coba kata kunci lain.' : 'Belum ada pejabat di atas pegawai ini di instansinya.' }}
						</li>
					@endforelse
				</ul>

				{{-- Calon = pemegang role tahap ini; role-nya mengikuti jabatan pegawai di Data Pegawai. --}}
				<p class="flex items-start gap-1.5 text-xs leading-relaxed text-slate-500">
					<i class="fa-solid fa-circle-info mt-0.5 text-slate-400"></i>
					<span>
						Nama belum tampil? Atur jabatan pegawainya menjadi {{ $supervisorModal['roleLabel'] }} di
						@if ($supervisorModal['canManageEmployees'])
							<a href="{{ route('master.users.index') }}" target="_blank" rel="noopener"
								class="font-semibold text-primary-700 underline underline-offset-2 hover:text-primary-800">halaman Data Pegawai<i
									class="fa-solid fa-arrow-up-right-from-square ml-1 text-[9px]"></i></a>.
						@else
							halaman Data Pegawai (oleh Admin OPD).
						@endif
					</span>
				</p>

				@if ($supervisorModal['replace'])
					<p class="text-xs text-slate-500">
						Pejabatnya sendiri berganti?
						<button type="button" wire:click="replaceOfficial('{{ $supervisorModal['replace']['role'] }}')"
							class="font-semibold text-primary-700 underline-offset-2 hover:underline">Ganti pejabat {{ $supervisorModal['replace']['name'] }}</button>
					</p>
				@endif
			</div>
		@endif

		<x-slot name="footer" class="flex items-center justify-between gap-2">
			<x-ui.button variant="secondary" wire:click="$set('showSupervisorModal', false)">Batal</x-ui.button>
			<x-ui.button variant="primary" wire:click="saveSupervisor" :disabled="! $supervisorChoiceId"
				wire:loading.attr="disabled" wire:target="saveSupervisor">
				<x-slot:icon><i class="fa-solid fa-check text-xs"></i></x-slot:icon>
				Simpan
			</x-ui.button>
		</x-slot>
	</x-ui.modal>

	{{-- Form Tambah Jabatan bersama (Data Jabatan & form Pegawai), dibuka dari langkah 2 wizard. --}}
	<livewire:position-form-modal />
</div>
