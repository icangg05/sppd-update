@extends('layouts.app')
@section('title', 'Detail Pegawai')
@section('page-title', 'Detail Pegawai')

@section('content')
	<div class="mx-auto max-w-6xl space-y-6 p-1">

		{{-- Header Halaman --}}
		<div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
			<div class="flex items-center gap-3">
				<div class="flex size-11 shrink-0 items-center justify-center rounded bg-primary-50 text-primary-600 ring-1 ring-primary-100">
					<i class="fa-solid fa-user-check text-lg"></i>
				</div>
				<div>
					<h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Detail Pegawai</h1>
					<p class="mt-0.5 text-sm text-slate-500">Informasi lengkap pegawai dan hak akses pengguna sistem.</p>
				</div>
			</div>
			<div class="flex flex-wrap items-center gap-2">
				<x-ui.button href="{{ route('master.users.index', array_filter(['type' => request('type')])) }}"
					variant="secondary" class="shrink-0">
					<x-slot name="icon"><i class="fa-solid fa-arrow-left text-xs"></i></x-slot>
					Kembali
				</x-ui.button>

				{{-- Impersonasi: hanya super_admin, tidak untuk dirinya sendiri, dan tidak untuk Tenaga Mitra (tanpa akun login). --}}
				@if (auth()->user()->hasRole('super_admin') && $user->id !== auth()->id() && ! $user->isTenagaMitra())
					{{-- Akun nonaktif & diblokir ditolak di rute impersonasi (sama seperti login asli), jadi tautan tidak dibuat. --}}
					@php
						[$loginUnavailableIcon, $loginUnavailableReason] = match (true) {
							! $user->is_active => ['fa-user-slash', 'Akun ini nonaktif. Aktifkan terlebih dahulu melalui menu Data Pegawai.'],
							$user->isLoginBlocked() => ['fa-user-lock', 'Akun ini sedang diblokir. Buka blokirnya terlebih dahulu melalui menu Data Pegawai.'],
							default => [null, null],
						};
					@endphp
					@if ($loginUnavailableReason)
						<span class="shrink-0" title="{{ $loginUnavailableReason }}">
							<x-ui.button variant="secondary" disabled>
								<x-slot name="icon"><i class="fa-solid {{ $loginUnavailableIcon }} text-xs"></i></x-slot>
								Salin Tautan Login
							</x-ui.button>
						</span>
					@else
						@php
							$impersonateUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
								'users.impersonate',
								now()->addMinutes(5),
								[
									'user' => $user,
									'by' => auth()->id(),
									'nonce' => \Illuminate\Support\Str::uuid()->toString(),
								],
							);
						@endphp
						<x-ui.button variant="secondary" class="shrink-0" x-data="{ copied: false }"
							x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($impersonateUrl) }}); copied = true; setTimeout(() => copied = false, 2000)"
							title="Salin tautan login sebagai {{ $user->name }}, lalu buka di jendela incognito agar sesi Anda tidak terganggu.">
							<x-slot name="icon"><i class="fa-solid text-xs" :class="copied ? 'fa-check text-emerald-600' : 'fa-user-secret'"></i></x-slot>
							<span x-text="copied ? 'Tautan Tersalin' : 'Salin Tautan Login'">Salin Tautan Login</span>
						</x-ui.button>
					@endif
				@endif

				<x-ui.button href="{{ route('master.users.edit', array_filter(['user' => $user, 'type' => request('type')])) }}"
					variant="primary" class="shrink-0">
					<x-slot name="icon"><i class="fa-solid fa-pen-to-square text-xs"></i></x-slot>
					Edit Data
				</x-ui.button>
			</div>
		</div>

		<div class="grid grid-cols-1 md:grid-cols-3 gap-6">

			{{-- Kolom Kiri: Ringkasan Profil --}}
			<div class="md:col-span-1 space-y-6">
				@php
					$nameParts = preg_split('/\s+/', trim($user->name ?? ''), -1, PREG_SPLIT_NO_EMPTY);
					$initials = strtoupper(mb_substr($nameParts[0] ?? '?', 0, 1)
						. (count($nameParts) > 1 ? mb_substr(end($nameParts), 0, 1) : ''));
				@endphp
				<div class="dash-enter overflow-hidden rounded border border-slate-200 bg-white shadow-sm">

					{{-- Pita gradien institusional --}}
					<div class="relative h-10 bg-linear-to-br from-primary-800 via-primary-700 to-primary-600">
						<div class="absolute inset-0 opacity-20"
							style="background-image: radial-gradient(circle at 1px 1px, #ffffff 1px, transparent 0); background-size: 18px 18px;">
						</div>
					</div>

					<div class="mt-4 flex flex-col items-center px-6 pb-6 text-center">
						{{-- Avatar monogram --}}
						<div
							class="flex size-24 items-center justify-center rounded-full border-4 border-white bg-primary-100 text-3xl font-bold text-primary-700 shadow-md ring-1 ring-slate-900/5">
							{{ $initials }}
						</div>

						<h3 class="mt-3 px-2 text-lg font-bold tracking-tight text-slate-900 text-balance">{{ $user->name }}</h3>
						<div class="mt-2 flex flex-wrap items-center justify-center gap-2">
							<x-ui.badge color="blue">
								<i class="fa-solid fa-shield-halved mr-1.5 text-[10px]"></i>
								{{ $user->primaryRoleLabel('Pegawai') }}
							</x-ui.badge>
							@if ($user->is_active)
								<span
									class="inline-flex items-center gap-1.5 rounded px-2 py-1 text-[11px] font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20 bg-emerald-50">
									<span class="size-1.5 rounded-full bg-emerald-500"></span> Aktif
								</span>
							@else
								<span
									class="inline-flex items-center gap-1.5 rounded px-2 py-1 text-[11px] font-medium text-rose-700 ring-1 ring-inset ring-rose-600/20 bg-rose-50">
									<span class="size-1.5 rounded-full bg-rose-500"></span> Nonaktif
								</span>
							@endif
							@if ($user->isLoginBlocked())
								<span title="Buka blokir melalui menu Data Pegawai (khusus Super Admin)"
									class="inline-flex items-center gap-1.5 rounded px-2 py-1 text-[11px] font-medium text-rose-700 ring-1 ring-inset ring-rose-600/20 bg-rose-50">
									<i class="fa-solid fa-user-lock text-[9px]"></i> Login Diblokir
								</span>
							@endif
						</div>

						{{-- Alert NIK (dibutuhkan untuk TTE; Tenaga Mitra tidak pernah menandatangani) --}}
						@if (!$user->nik && ! $user->isTenagaMitra())
							<div class="mt-4 flex w-full items-start gap-2.5 rounded border border-amber-200 bg-amber-50/70 p-3 text-left">
								<i class="fa-solid fa-circle-exclamation mt-0.5 shrink-0 text-sm text-amber-600"></i>
								<p class="text-[11px] font-medium leading-relaxed text-amber-800">
									<strong>NIK belum terisi.</strong> Lengkapi NIK di menu Edit Data pegawai sebelum melakukan TTE.
								</p>
							</div>
						@endif
					</div>
				</div>
			</div>

			{{-- Kolom Kanan: Detail Informasi --}}
			<div class="md:col-span-2">
				<div class="dash-enter rounded border border-slate-200 bg-white p-6 shadow-sm">
					<div class="mb-5 flex items-center gap-3 border-b border-slate-100 pb-4">
						<div class="flex size-9 shrink-0 items-center justify-center rounded bg-primary-50 text-primary-600 ring-1 ring-primary-100">
							<i class="fa-regular fa-id-card"></i>
						</div>
						<div>
							<h3 class="text-sm font-bold text-slate-800">Informasi Detail</h3>
							<p class="text-xs text-slate-500">Identitas, kontak, dan penempatan pegawai.</p>
						</div>
					</div>

					<div class="grid grid-cols-1 sm:grid-cols-2 gap-y-5 gap-x-6">

						<div class="space-y-1">
							<label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider">NIP / ID Sistem</label>
							<p
								class="text-sm font-mono font-semibold text-slate-800 bg-slate-50 px-2.5 py-1.5 rounded border border-slate-100 inline-block">
								{{ $user->nip ?? '-' }}</p>
						</div>

						<div class="space-y-1">
							<label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider">Nomor Induk Kependudukan
								(NIK)</label>
							<p
								class="text-sm font-mono font-semibold text-slate-800 {{ $user->nik ? 'bg-slate-50 border-slate-100' : 'bg-amber-50/50 border-amber-100 text-amber-700' }} px-2.5 py-1.5 rounded border inline-block">
								{{ $user->nik ?? 'Belum Diatur' }}</p>
						</div>

						@if ($user->isTenagaMitra())
							<div class="space-y-1 sm:col-span-2">
								<label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider">Akun Login</label>
								<p class="text-sm font-medium text-slate-500">Tidak ada. Tenaga Mitra hanya dicatat untuk perjalanan dinas, tanpa akun login.</p>
							</div>
						@else
							<div class="space-y-1">
								<label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider">Username</label>
								<p class="text-sm font-medium text-slate-800"><i
										class="fa-solid fa-at mr-1.5 text-slate-500"></i>{{ $user->username }}</p>
							</div>

							<div class="space-y-1">
								<label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider">Alamat Email</label>
								<p class="text-sm font-medium text-slate-800"><i
										class="fa-regular fa-envelope mr-1.5 text-slate-500"></i>{{ $user->email ?? '-' }}</p>
							</div>

							<div class="space-y-1">
								<label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider">Notifikasi Telegram</label>
								@if ($user->telegram_chat_id)
									<x-ui.badge color="sky">
										<i class="fa-brands fa-telegram mr-1.5"></i>
										Terhubung{{ $user->telegram_username ? ' · @' . $user->telegram_username : '' }}
										@unless ($user->telegram_notify)
											(dinonaktifkan pengguna)
										@endunless
									</x-ui.badge>
								@else
									<x-ui.badge color="slate">
										<i class="fa-brands fa-telegram mr-1.5"></i>
										Belum terhubung
									</x-ui.badge>
								@endif
							</div>
						@endif

						<div class="sm:col-span-2 my-2">
							<hr class="border-slate-100">
						</div>

						<div class="sm:col-span-2 space-y-1">
							<label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider">Golongan / Pangkat</label>
							<p class="text-sm font-semibold text-slate-800">
								<i
									class="fa-solid fa-award mr-1.5 text-slate-500"></i>{{ $user->rank ? $user->rank->name . ' (' . $user->rank->group . ')' : '-' }}
							</p>
						</div>

						<div class="sm:col-span-2 space-y-1">
							<label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider">Jabatan</label>
							<p class="text-sm font-semibold text-slate-800">
								<i class="fa-solid fa-briefcase mr-1.5 text-slate-500"></i>{{ $user->isDprdMember() ? (\App\Enums\DprdJabatan::tryFrom($user->dprd_jabatan ?? '')?->label(true) ?? ($user->dprd_jabatan ?? '-')) : ($user->position?->name ?? '-') }}
							</p>
						</div>

						<div class="sm:col-span-2 space-y-1">
							<label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider">Instansi / Unit Kerja
								(OPD)</label>
							<div class="p-3 bg-slate-50 border border-slate-100 rounded flex items-center gap-3">
								<div class="flex h-8 w-8 shrink-0 items-center justify-center rounded bg-primary-50 text-primary-600">
									<i class="fa-solid fa-building text-sm"></i>
								</div>
								<p class="text-sm font-bold text-slate-800">{{ $user->department?->name ?? 'Belum ada instansi' }}</p>
							</div>
						</div>

					</div>
				</div>

				{{-- Riwayat Perjalanan Dinas: pencarian & pagination lewat Livewire (tanpa muat ulang halaman). --}}
				<livewire:user-trip-history :user-id="$user->id" />
			</div>

		</div>
	</div>
@endsection
