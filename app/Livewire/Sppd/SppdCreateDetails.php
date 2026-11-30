<?php

namespace App\Livewire\Sppd;

use App\Enums\ApprovalStatus;
use App\Enums\SppdDomain;
use App\Enums\SppdStatus;
use App\Models\Budget;
use App\Models\Country;
use App\Models\Department;
use App\Models\HostedUser;
use App\Models\ForeignCity;
use App\Models\Province;
use App\Models\Regency;
use App\Models\SppdApproval;
use App\Models\SppdCategory;
use App\Models\SppdFollower;
use App\Livewire\Concerns\InteractsWithToast;
use App\Models\SppdRequest;
use App\Models\User;
use App\Services\AppSettings;
use App\Services\ApproverNotifier;
use App\Services\ImageCompressor;
use App\Services\QueueHealthService;
use App\Services\SppdFinanceOfficials;
use App\Services\SppdParticipants;
use App\Services\SppdWorkflowService;
use App\Support\DocumentFolder;
use App\Support\SppdDemoData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;

#[Layout('layouts.app')]
class SppdCreateDetails extends Component
{
  use WithFileUploads;
  use InteractsWithToast;

  // Route inputs
  public int $user_id;
  public string $domain;
  public ?int $sppd_id = null;

  /**
   * Unit kerja pemilik SPPD (sppd_requests.department_id): anggaran, kop surat, alur, dan aturan
   * instansi (Inspektorat, Sabtu bawaan) mengikutinya. Sama dengan unit pelaksana, kecuali pelaksana
   * dari luar unit kerja pembuat (lihat SppdParticipants::ownerDepartmentFor).
   */
  #[Locked]
  public ?int $department_id = null;

  // Form inputs
  public ?int $budget_id = null;
  public ?int $category_id = null;
  public string $purpose = '';
  public string $problem = '';
  public string $facts = '';
  public string $analysis = '';

  public string $start_date;
  public string $end_date;
  /**
   * Dalam daerah: hari Sabtu/Minggu ikut dihitung sebagai lama perjalanan? Dipilih pembuat SPPD.
   * Awalnya Sabtu tercentang untuk Puskesmas & Rumah Sakit (DepartmentType::checksSaturdayByDefault),
   * Minggu selalu kosong. Hari yang tidak dicentang tidak bisa jadi tanggal berangkat/kembali.
   */
  public bool $counts_saturday = false;
  public bool $counts_sunday = false;
  public string $transport_type = '';
  public string $transport_name = '';
  /** Pilihan dropdown kendaraan; OTHER_TRANSPORT membuka isian manual `transport_name`. */
  public string $transport_choice = '';
  public string $departure_place = '';
  public string $urgency = 'Biasa';

  public string $spt_date = '';
  public string $sppd_date = '';
  public ?string $document_number = null;
  public $attachment;

  /** Jabatan perjalanan pelaksana (khusus Inspektorat), dipilih di modal konfirmasi. */
  public string $travel_position = '';

  // Followers
  public array $followers = [];
  public array $follower_positions = [];
  public string $searchFollower = '';
  /** Tab daftar pengikut: 'unit' (unit kerja saya) atau 'luar' (pegawai di luar unit kerja/OPD). */
  public string $followerTab = 'unit';

  // Destinations
  public array $destinations = [];

  /** Nilai pilihan kota luar negeri "Kota lain (ketik manual)". */
  public const OTHER_CITY = '__other__';

  /** Pilihan nama kendaraan per jenis angkutan (tercetak di dokumen SPPD). */
  public const TRANSPORT_OPTIONS = [
    'Darat' => ['Mobil', 'Bus', 'Motor', 'Kereta Api'],
    'Laut' => ['Kapal', 'Speedboat'],
    'Udara' => ['Pesawat', 'Helikopter'],
  ];

  /** Nilai pilihan kendaraan "Lainnya (ketik manual)". */
  public const OTHER_TRANSPORT = '__other__';

  /** Memo daftar kota per negara selama satu request (dipanggil per baris tujuan saat render). */
  protected array $citiesByCountry = [];

  // Modal Confirmation Control
  public bool $showConfirmModal = false;

  /** Memo allowsClashingTrips() selama satu request (pelaksana tidak berubah). */
  private ?bool $allowsClashingTrips = null;

  /** Memo unit pemilik selama satu request. */
  private ?Department $ownerMemo = null;

  public function mount(): void
  {
    abort_unless(Auth::user()->can('sppd.create'), 403, 'Anda tidak memiliki izin untuk mengisi detail SPPD.');

    $sppdId = request('sppd_id') ? (int) request('sppd_id') : null;

    if ($sppdId) {
      $sppd = SppdRequest::with(['destinations', 'followers', 'user.department'])->findOrFail($sppdId);
      $this->sppd_id = $sppd->id;
      $this->user_id = $sppd->user_id;
      $this->department_id = $sppd->department_id ?? $sppd->user?->department_id;
      $this->domain = $sppd->domain->value;

      $this->budget_id = $sppd->budget_id;
      $this->category_id = $sppd->category_id;
      $this->purpose = $sppd->purpose;
      $this->problem = $sppd->problem ?? '';
      $this->facts = $sppd->facts ?? '';
      $this->analysis = $sppd->analysis ?? '';
      $this->start_date = $sppd->start_date->format('Y-m-d');
      $this->end_date = $sppd->end_date->format('Y-m-d');
      $this->transport_type = $sppd->transport_type ?? '';
      $this->transport_name = $sppd->transport_name ?? '';
      $this->transport_choice = $this->transportChoiceFor($this->transport_name);
      $this->departure_place = $sppd->departure_place ?? '';
      $this->urgency = $sppd->urgency ?? 'Biasa';
      $this->spt_date = $sppd->spt_date ? $sppd->spt_date->format('Y-m-d') : '';
      $this->sppd_date = $sppd->sppd_date ? $sppd->sppd_date->format('Y-m-d') : '';
      $this->document_number = $sppd->document_number;
      $this->travel_position = $sppd->travel_position ?? '';
      $this->counts_saturday = $sppd->countsSaturday();
      $this->counts_sunday = $sppd->countsSunday();

      $this->followers = $sppd->followers->pluck('user_id')->toArray();
      $this->follower_positions = $sppd->followers->pluck('travel_position', 'user_id')->toArray();

      $this->destinations = [];
      foreach ($sppd->destinations as $dest) {
        $isDalamDaerah = $this->domain === 'dalam_daerah';
        $this->destinations[] = [
          'province_id' => $dest->province_id,
          'regency_id' => $dest->regency_id,
          'country' => $dest->country ?? '',
          'city' => $dest->city ?? '',
          'city_choice' => $this->cityChoiceFor($dest->country, $dest->city),
          'address' => $isDalamDaerah ? '' : $dest->address,
          'address_only' => $isDalamDaerah ? $dest->address : '',
        ];
      }

      $user = $sppd->user;
    } else {
      $this->user_id = (int) request('user_id');
      $this->domain = request('domain', 'dalam_daerah');

      // Tanggal perjalanan sengaja kosong sampai dipilih sendiri: tanggal bawaan membuat
      // pengikut yang SPPD-nya kebetulan beririsan tampak bentrok padahal belum tentu.
      $this->start_date = '';
      $this->end_date = '';
      $this->spt_date = date('Y-m-d');
      $this->sppd_date = date('Y-m-d');

      $user = User::with('department')->find($this->user_id);
      if (! $user) {
        redirect()->route('sppd.create')->with('error', 'Pegawai tidak ditemukan.');
        return;
      }

      // Pegawai dari tab Unit kerja saya, atau dari luar unit kerja (SPPD milik unit kerja pembuat).
      $owner = app(SppdParticipants::class)->ownerDepartmentFor(Auth::user(), $user);
      abort_unless($owner !== null, 403, 'Pegawai ini tidak dapat dipilih sebagai pelaksana.');
      $this->department_id = $owner->id;
      $this->ownerMemo = $owner;

      $this->counts_saturday = $owner->type?->checksSaturdayByDefault() ?? false;
      $this->counts_sunday = false;

      $isInspektorat = $owner->usesManualNumbering();
      if ($isInspektorat) {
        $this->document_number = '090 / isi_nomor / ST / INSP./ 2026';
      }

      $this->destinations = [$this->emptyDestination()];

      // SPPD aktif lain tidak menghalangi: yang dicek adalah bentrok tanggal saat diajukan.

      // Alur wajib lengkap (semua tahap punya pejabat pasti) sebelum mengisi detail.
      if (! SppdWorkflowService::isComplete(app(SppdWorkflowService::class)->simulateApprovals($this->applicant(), $this->domain))) {
        redirect()->route('sppd.create', ['user_id' => $user->getRouteKey(), 'domain' => $this->domain])
          ->with('error', 'Alur persetujuan ' . $user->name . ' belum lengkap. Lengkapi atau pilih pejabat pada tahap yang masih kosong terlebih dahulu.');
        return;
      }
    }

    $this->authorizeOwner();
  }

  /** SPPD hanya diisi/diperbaiki oleh pengguna yang lingkupnya mencakup unit pemilik (Super Admin: semua). */
  private function authorizeOwner(): void
  {
    $ids = app(SppdParticipants::class)->scopeIds(Auth::user());
    abort_unless($ids === null || $ids->contains($this->department_id), 403, 'Unauthorized action.');
  }

  /** Unit kerja pemilik SPPD. */
  private function owner(): ?Department
  {
    return $this->ownerMemo ??= $this->department_id ? Department::find($this->department_id) : null;
  }

  /** Pelaksana dalam konteks SPPD: pegawai luar unit kerja ditempatkan di unit pemilik (HostedUser). */
  private function applicant(): User
  {
    return HostedUser::forOwner(User::with('department')->findOrFail($this->user_id), $this->owner());
  }

  public function setFollowerTab(string $tab): void
  {
    $this->followerTab = $tab === 'luar' && $this->showsFollowerTabs() ? 'luar' : 'unit';
    $this->searchFollower = '';
  }

  /**
   * Tab pengikut Unit kerja / Luar unit kerja: pembuat yang bisa memilih pegawai di luar lingkupnya, dan
   * Super Admin (permintaan user 2026-11-28; untuk Super Admin "dalam" = zona data unit pemilik SPPD).
   * Pilih pelaksana Super Admin tetap tanpa tab karena daftarnya sudah memuat semua pegawai.
   */
  private function showsFollowerTabs(): bool
  {
    return Auth::user()->hasRole('super_admin') || app(SppdParticipants::class)->canPickExternal(Auth::user());
  }

  /** Pegawai ini di luar tab Unit kerja (diberi keterangan asal instansinya). */
  private function isOutsideFollowerUnit(User $user): bool
  {
    if (! Auth::user()->hasRole('super_admin')) {
      return app(SppdParticipants::class)->isExternal(Auth::user(), $user);
    }

    $zone = $this->owner()?->dataZoneIds();

    return $zone !== null && ! $zone->contains((int) $user->department_id);
  }

  /**
   * Saat provinsi sebuah tujuan diganti, kosongkan kabupaten/kota-nya agar tidak
   * tertinggal pilihan dari provinsi sebelumnya (yang kini tidak valid).
   */
  public function updated($name, $value): void
  {
    // Nama kendaraan mengikuti jenis angkutan; kosongkan bila tidak lagi cocok
    // (termasuk isian manual, karena ditulis untuk jenis angkutan sebelumnya).
    if ($name === 'transport_type' && ! in_array($this->transport_choice, $this->transportNames(), true)) {
      $this->transport_choice = '';
      $this->transport_name = '';
    }

    if ($name === 'transport_choice') {
      $this->transport_name = $value === self::OTHER_TRANSPORT ? '' : (string) $value;
    }

    if (preg_match('/^destinations\.(\d+)\.province_id$/', $name, $m)) {
      $this->destinations[(int) $m[1]]['regency_id'] = '';
    }

    // Luar negeri: ganti negara mengosongkan kota; pilihan kota dari daftar
    // langsung mengisi `city`, sedangkan "Kota lain" membuka isian manual.
    if (preg_match('/^destinations\.(\d+)\.country$/', $name, $m)) {
      $this->destinations[(int) $m[1]]['city'] = '';
      $this->destinations[(int) $m[1]]['city_choice'] = '';
    }

    if (preg_match('/^destinations\.(\d+)\.city_choice$/', $name, $m)) {
      $this->destinations[(int) $m[1]]['city'] = $value === self::OTHER_CITY ? '' : (string) $value;
    }
  }

  /** Nama kendaraan yang sesuai dengan jenis angkutan terpilih. */
  public function transportNames(): array
  {
    return self::TRANSPORT_OPTIONS[$this->transport_type] ?? [];
  }

  /** Pilihan dropdown untuk data tersimpan: kendaraan dari daftar, atau "Lainnya" bila diketik manual. */
  protected function transportChoiceFor(string $name): string
  {
    if ($name === '') {
      return '';
    }

    return in_array($name, $this->transportNames(), true) ? $name : self::OTHER_TRANSPORT;
  }

  /** Nama kota (urut abjad) milik negara tujuan luar negeri. */
  public function getCitiesForCountry(?string $country): array
  {
    if (blank($country)) {
      return [];
    }

    return $this->citiesByCountry[$country] ??= ForeignCity::whereHas('country', fn ($q) => $q->where('name', $country))
      ->orderBy('name')
      ->pluck('name')
      ->all();
  }

  /** Pilihan dropdown kota untuk data tersimpan: kota dari daftar, atau "Kota lain" bila diketik manual. */
  protected function cityChoiceFor(?string $country, ?string $city): string
  {
    if (blank($city)) {
      return '';
    }

    $match = collect($this->getCitiesForCountry($country))
      ->first(fn ($name) => mb_strtolower($name) === mb_strtolower($city));

    return $match ?? self::OTHER_CITY;
  }

  public function getRegenciesForProvince($provinceId)
  {
    if (empty($provinceId)) {
      return collect();
    }

    $query = Regency::where('province_id', $provinceId)->orderBy('name');

    if ($this->domain === 'lddp') {
      $query->where('name', 'NOT LIKE', '%' . config('sppd.home_base_regency_keyword') . '%');
    }

    return $query->get();
  }

  public function addDestination(): void
  {
    if (count($this->destinations) >= 4) {
      return;
    }

    $this->destinations[] = $this->emptyDestination();
  }

  /** Baris tujuan kosong; LDDP otomatis memakai provinsi induk. */
  protected function emptyDestination(): array
  {
    $seSultra = $this->domain === 'lddp'
      ? Province::where('name', config('sppd.default_province_name'))->first()
      : null;

    return [
      'province_id' => $seSultra?->id ?? '',
      'regency_id' => '',
      'country' => '',
      'city' => '',
      'city_choice' => '',
      'address' => '',
      'address_only' => '',
    ];
  }

  public function removeDestination(int $index): void
  {
    if (count($this->destinations) <= 1) {
      return;
    }

    unset($this->destinations[$index]);
    $this->destinations = array_values($this->destinations);
  }

  public function openConfirmModal(): void
  {
    // Umpan balik dini: jangan buka modal konfirmasi bila worker queue mati,
    // karena notifikasi ke pejabat tidak akan terkirim.
    if (! app(QueueHealthService::class)->isWorkerHealthy()) {
      $this->toastError($this->queueDownMessage());
      return;
    }

    try {
      $this->validate([
        'budget_id' => 'required|exists:budgets,id',
        'category_id' => 'required|exists:sppd_categories,id',
        'purpose' => 'required|string|max:1000',
        'problem' => 'nullable|string',
        'facts' => 'nullable|string',
        'analysis' => 'nullable|string',
        'start_date' => ['required', 'date', $this->workdayRule('berangkat')],
        'end_date' => ['required', 'date', 'after_or_equal:start_date', $this->workdayRule('kembali')],
        'transport_type' => ['nullable', Rule::in(array_keys(self::TRANSPORT_OPTIONS))],
        'transport_name' => $this->transport_choice === self::OTHER_TRANSPORT
          ? ['required', 'string', 'max:255']
          : ['nullable', Rule::in($this->transportNames())],
        'departure_place' => 'nullable|string|max:255',
        'urgency' => 'nullable|string|max:255',
        'spt_date' => 'nullable|date',
        'sppd_date' => 'nullable|date',
        'document_number' => 'nullable|string|max:255',
        // Gambar & berkas lain punya batas sendiri (Pengaturan Aplikasi).
        'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png,webp', 'max:' . app(AppSettings::class)->uploadMaxKb(ImageCompressor::isImage($this->attachment))],
        'destinations' => 'required|array|min:1',
        'destinations.*.province_id' => 'required_if:domain,lddp,ldlp',
        'destinations.*.regency_id' => 'required_if:domain,lddp,ldlp',
        'destinations.*.country' => ['required_if:domain,luar_negeri', Rule::exists('countries', 'name')],
        'destinations.*.city' => 'required_if:domain,luar_negeri|string|max:150',
        'destinations.*.address' => 'required_if:domain,lddp,ldlp,luar_negeri|string|max:500',
        'destinations.*.address_only' => 'required_if:domain,dalam_daerah|string|max:500',
        'followers' => 'nullable|array',
        'followers.*' => 'exists:users,id',
      ], [
        'destinations.*.country.required_if' => 'Negara tujuan wajib dipilih.',
        'destinations.*.country.exists' => 'Negara tujuan tidak valid.',
        'destinations.*.city.required_if' => 'Kota tujuan wajib diisi.',
        'transport_name.in' => 'Nama kendaraan tidak sesuai dengan jenis angkutan.',
        'transport_name.required' => 'Nama kendaraan wajib diketik.',
      ]);
    } catch (\Illuminate\Validation\ValidationException $e) {
      // Toast ringkas selain error inline, lalu lempar ulang agar modal tetap
      // tertahan dan pesan @error tetap tampil di masing-masing field.
      $count = $e->validator->errors()->count();
      $this->toastError(
        "Ada {$count} isian yang belum lengkap atau tidak valid. Silakan periksa kembali formulir.",
        'Gagal Mengajukan',
      );
      throw $e;
    }

    if ($scopeError = $this->participantScopeError()) {
      $this->toastError($scopeError, 'Gagal Mengajukan');
      return;
    }

    if (! $this->sppd_id && ! SppdWorkflowService::isComplete(app(SppdWorkflowService::class)->simulateApprovals($this->applicant(), $this->domain))) {
      $this->toastError('Alur persetujuan belum lengkap. Kembali ke Tahap 1 untuk melengkapi pejabatnya.', 'Gagal Mengajukan');
      return;
    }

    if ($busy = $this->busyTravelerMessage()) {
      $this->addError('start_date', $busy);
      $this->toastError($busy, 'Gagal Mengajukan');
      return;
    }

    $this->showConfirmModal = true;
  }

  public function closeConfirmModal(): void
  {
    $this->showConfirmModal = false;
  }

  /**
   * DPA harus milik unit pemilik, dan pengikut harus calon dari tab Unit kerja saya / Luar unit kerja
   * (pengikut yang sudah tersimpan di SPPD yang diperbaiki tetap sah). Pesan kesalahan, atau null.
   */
  private function participantScopeError(): ?string
  {
    if ($this->budget_id && ! $this->budgetQuery()->whereKey($this->budget_id)->exists()) {
      $this->addError('budget_id', 'DPA ini bukan milik unit kerja pemilik SPPD.');

      return 'DPA yang dipilih bukan milik unit kerja pemilik SPPD.';
    }

    $ids = array_values(array_unique(array_map('intval', $this->followers)));
    if ($ids === []) {
      return null;
    }

    $pelaksana = User::findOrFail($this->user_id);
    // Super Admin tidak dibatasi zona (seperti sebelumnya): pegawai aktif mana pun, bukan akun admin,
    // sesuai status DPRD pelaksana. Pengguna lain: calon tab Unit kerja saya + Luar unit kerja.
    $internal = Auth::user()->hasRole('super_admin')
      ? $this->dprdMatching(User::where('is_active', true)->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'admin_opd'])), $pelaksana)
      : $this->followerCandidatesQuery($pelaksana);
    $allowed = $internal->whereKey($ids)->pluck('id')
      ->merge($this->followerExternalQuery($pelaksana)->whereKey($ids)->pluck('id'))
      ->merge($this->sppd_id ? SppdFollower::where('sppd_request_id', $this->sppd_id)->pluck('user_id') : [])
      ->map(fn ($id) => (int) $id);
    $invalid = array_diff($ids, $allowed->all());
    if (in_array($pelaksana->id, $ids, true)) {
      $invalid[] = $pelaksana->id;
    }

    if ($invalid === []) {
      return null;
    }

    $names = User::whereKey($invalid)->pluck('name')->join(', ');
    $this->addError('followers', "Pengikut tidak dapat dipilih: {$names}.");

    return "Pengikut tidak dapat dipilih: {$names}.";
  }

  /**
   * Pesan penolakan bila tanggal perjalanan bentrok dengan SPPD lain milik pelaksana atau
   * pengikut (di OPD mana pun), atau null. SPPD aktif yang tanggalnya tidak bentrok boleh.
   * SPPD Inspektorat tidak pernah ditolak karena bentrok (lihat allowsClashingTrips).
   */
  private function busyTravelerMessage(): ?string
  {
    $period = $this->travelPeriod();
    if (! $period || $this->allowsClashingTrips()) {
      return null;
    }

    $travelers = $this->travelers();
    $clashes = SppdRequest::clashingForUsers($travelers, $period[0], $period[1], $this->sppd_id);

    foreach ($travelers as $traveler) {
      if (isset($clashes[$traveler->id])) {
        return "{$traveler->name} {$clashes[$traveler->id]->clashMessage()}";
      }
    }

    return null;
  }

  /**
   * SPPD Inspektorat (unit pemilik) boleh bertanggal bentrok dengan SPPD lain, untuk pelaksana
   * maupun pengikutnya (lihat Department::allowsClashingTrips). Instansi lain tetap dicek.
   */
  private function allowsClashingTrips(): bool
  {
    return $this->allowsClashingTrips ??= (bool) $this->owner()?->allowsClashingTrips();
  }

  /** Pelaksana lalu pengikut sesuai urutan dipilih. */
  private function travelers(): Collection
  {
    $ids = [$this->user_id, ...array_map('intval', $this->followers)];

    return User::whereIn('id', $ids)->get()
      ->sortBy(fn (User $u) => array_search($u->id, $ids, true))
      ->values();
  }

  /**
   * Rentang tanggal yang sudah terpakai SPPD lain milik pelaksana atau pengikut terpilih,
   * untuk dinonaktifkan di kalender. Pengecekan otoritatif tetap busyTravelerMessage().
   *
   * @return list<array{start:string, end:string, label:string}>
   */
  private function blockedRanges(): array
  {
    if ($this->allowsClashingTrips()) {
      return [];
    }

    $travelers = $this->travelers();
    $trips = SppdRequest::scheduledForUsers($travelers, $this->sppd_id);

    $ranges = [];
    foreach ($travelers as $traveler) {
      foreach ($trips[$traveler->id] ?? [] as $trip) {
        $ranges[$trip->id] ??= [
          'start' => $trip->start_date->format('Y-m-d'),
          'end' => $trip->end_date->format('Y-m-d'),
          'label' => "{$trip->periodLabel(true)} ({$traveler->name})",
        ];
      }
    }

    return array_values($ranges);
  }

  /** Tanggal berangkat & kembali yang valid (kembali tidak sebelum berangkat), atau null. */
  private function travelPeriod(): ?array
  {
    try {
      $start = Carbon::createFromFormat('!Y-m-d', $this->start_date);
      $end = Carbon::createFromFormat('!Y-m-d', $this->end_date);
    } catch (\Throwable) {
      return null;
    }

    return $start && $end && $end->gte($start) ? [$start, $end] : null;
  }

  /** Hari yang tidak dihitung (0 = Minggu, 6 = Sabtu) menurut centang: dinonaktifkan di kalender. */
  private function offDays(): array
  {
    return SppdDomain::tryFrom($this->domain)?->offDays($this->counts_saturday, $this->counts_sunday) ?? [];
  }

  /** Dalam daerah, Sabtu/Minggu yang tidak dicentang tidak dihitung, jadi tidak boleh jadi hari berangkat/kembali. */
  private function workdayRule(string $moment): \Closure
  {
    return function (string $attribute, mixed $value, \Closure $fail) use ($moment) {
      $domain = SppdDomain::tryFrom($this->domain);
      if (! $domain?->hasWeekendChoice()) {
        return;
      }

      try {
        $date = Carbon::parse($value);
      } catch (\Throwable) {
        return; // Format tanggal sudah ditangani aturan 'date'.
      }

      if (! $domain->isOffDay($date, $this->counts_saturday, $this->counts_sunday)) {
        return;
      }

      $day = $date->isSaturday() ? 'Sabtu' : 'Minggu';
      $fail("Perjalanan dalam daerah tidak bisa {$moment} pada hari {$day}, karena hari {$day} tidak dihitung. Centang \"Hitung hari {$day}\" atau pilih hari lain.");
    };
  }

  /** Centang Sabtu/Minggu diubah setelah tanggal dipilih: periksa ulang tanggalnya saat itu juga. */
  public function updatedCountsSaturday(): void
  {
    $this->revalidateTravelDates();
  }

  public function updatedCountsSunday(): void
  {
    $this->revalidateTravelDates();
  }

  private function revalidateTravelDates(): void
  {
    $this->resetValidation(['start_date', 'end_date']);
    $validator = Validator::make(
      ['start_date' => $this->start_date, 'end_date' => $this->end_date],
      [
        'start_date' => ['nullable', 'date', $this->workdayRule('berangkat')],
        'end_date' => ['nullable', 'date', $this->workdayRule('kembali')],
      ],
    );
    foreach ($validator->errors()->messages() as $field => $messages) {
      $this->addError($field, $messages[0]);
    }
  }

  public function submit()
  {
    // Gerbang otoritatif: tolak bila worker queue tidak berjalan, sehingga
    // notifikasi Telegram ke approver dijamin dapat dikirim.
    if (! app(QueueHealthService::class)->isWorkerHealthy()) {
      $this->toastError($this->queueDownMessage());
      $this->showConfirmModal = false;
      return;
    }

    // Gerbang akhir: SPPD di OPD lain bisa saja terbit setelah modal konfirmasi dibuka.
    if (! $this->travelPeriod()) {
      $this->toastError('Tanggal kembali tidak boleh sebelum tanggal berangkat.', 'Gagal Mengajukan');
      $this->showConfirmModal = false;
      return;
    }
    if ($busy = $this->busyTravelerMessage()) {
      $this->toastError($busy, 'Gagal Mengajukan');
      $this->showConfirmModal = false;
      return;
    }
    if ($scopeError = $this->participantScopeError()) {
      $this->toastError($scopeError, 'Gagal Mengajukan');
      $this->showConfirmModal = false;
      return;
    }

    $user = User::with('department')->findOrFail($this->user_id);
    $usesTravelPositions = $this->usesTravelPositions();

    // Inspektorat dalam daerah: jabatan perjalanan pelaksana & pengikut dipilih di modal ini, jadi
    // modal tetap terbuka agar pesan error tampil di samping pilihannya dan bisa langsung diperbaiki.
    if ($usesTravelPositions && $missing = $this->missingTravelPositions($user)) {
      // Sebut namanya: dengan banyak pengikut, baris yang terlewat bisa saja tidak terlihat di layar.
      $listed = implode(', ', array_slice($missing, 0, 3)) . (count($missing) > 3 ? ', dan ' . (count($missing) - 3) . ' lainnya' : '');
      $this->toastError("Jabatan belum dipilih untuk: {$listed}.", 'Data Belum Lengkap');
      return;
    }
    // Luar daerah (atau OPD lain): alur normal, jabatan perjalanan tidak disimpan.
    $travelPosition = $usesTravelPositions ? $this->travel_position : null;
    $followerPositions = $usesTravelPositions ? $this->follower_positions : [];
    // Pilihan Sabtu/Minggu disimpan per SPPD; domain selain dalam daerah menghitung semua hari.
    $weekendChoice = SppdDomain::tryFrom($this->domain)?->hasWeekendChoice() ?? false;
    $countsSaturday = $weekendChoice ? $this->counts_saturday : null;
    $countsSunday = $weekendChoice ? $this->counts_sunday : null;
    // PPTK, KPA, Bendahara tersimpan untuk pelaksana (dipilih di Portal Dokumen SPPD sebelumnya) dicatat
    // ke SPPD. Yang belum dipilih tidak ikut, jadi isi SPPD yang sudah ada (mis. saat perbaikan) tidak terhapus.
    // Pelaksana luar unit kerja: pilihan untuk unit pemilik (HostedUser), bukan pilihan di OPD asalnya.
    $financeAttributes = app(SppdFinanceOfficials::class)->attributesFor($this->applicant());

    try {
      DB::transaction(function () use (&$sppd, $travelPosition, $followerPositions, $countsSaturday, $countsSunday, $financeAttributes) {
        if ($this->sppd_id) {
          $sppd = SppdRequest::findOrFail($this->sppd_id);

          $attachmentPath = $sppd->attachment;
          if ($this->attachment) {
            $attachmentPath = app(ImageCompressor::class)->storeWithOriginalName($this->attachment, DocumentFolder::path('dokumen-pendukung'));
          }

          // Ringkasan relasi (tujuan & pengikut) untuk dicatat ke log aktivitas,
          // karena perubahannya tidak terekam otomatis (tabel terpisah, di-recreate).
          $summarizeRelations = function (SppdRequest $s): array {
            return [
              'destinations' => $s->destinations()->with('regency')->orderBy('id')->get()
                ->map(fn ($d) => collect([$d->address, $d->place_name])->filter()->implode(', '))
                ->implode(' | '),
              'followers' => $s->followers()->with('user')->orderBy('id')->get()
                ->map(fn ($f) => ($f->user?->name ?? ('#' . $f->user_id)) . ($f->travel_position ? " ({$f->travel_position})" : ''))
                ->implode(', '),
            ];
          };
          $relationsBefore = $summarizeRelations($sppd);
          $activityMaxBefore = (int) \Spatie\Activitylog\Models\Activity::max('id');

          $sppd->update([
            'budget_id' => $this->budget_id,
            'category_id' => $this->category_id,
            'purpose' => $this->purpose,
            'problem' => $this->problem,
            'facts' => $this->facts,
            'analysis' => $this->analysis,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'transport_type' => $this->transport_type,
            'transport_name' => $this->transport_name,
            'departure_place' => $this->departure_place,
            'domain' => $this->domain,
            'counts_saturday' => $countsSaturday,
            'counts_sunday' => $countsSunday,
            'urgency' => $this->urgency,
            'sppd_date' => $this->sppd_date,
            'spt_date' => $this->spt_date,
            'document_number' => $this->document_number,
            'travel_position' => $travelPosition,
            'attachment' => $attachmentPath,
            'revision_note' => null,
            'reviser_id' => null,
          ] + $financeAttributes);

          // Data dokumen berubah: TTE lama tidak berlaku (pengaman bila belum direset saat revisi).
          $sppd->resetDigitalSignatures();

          $sppd->destinations()->delete();
          $sppd->followers()->delete();

          $this->saveDestinations($sppd);

          // Save followers
          if (! empty($this->followers)) {
            foreach ($this->followers as $userId) {
              $sppd->followers()->create([
                'user_id' => $userId,
                'travel_position' => $followerPositions[$userId] ?? null,
              ]);
            }
          }

          // Catat perubahan relasi (tujuan/pengikut) ke log aktivitas bila berubah.
          $relationsAfter = $summarizeRelations($sppd);
          $relOld = [];
          $relNew = [];
          foreach (['destinations', 'followers'] as $key) {
            if ($relationsBefore[$key] !== $relationsAfter[$key]) {
              $relOld[$key] = $relationsBefore[$key];
              $relNew[$key] = $relationsAfter[$key];
            }
          }
          if (! empty($relNew)) {
            // Gabungkan ke log otomatis dari update() agar tetap satu kesatuan.
            $autoLog = \Spatie\Activitylog\Models\Activity::where('subject_type', SppdRequest::class)
              ->where('subject_id', $sppd->id)
              ->where('id', '>', $activityMaxBefore)
              ->latest('id')
              ->first();

            if ($autoLog) {
              $changes = $autoLog->attribute_changes;
              $autoLog->attribute_changes = [
                'old'        => array_merge((array) data_get($changes, 'old', []), $relOld),
                'attributes' => array_merge((array) data_get($changes, 'attributes', []), $relNew),
              ];
              $autoLog->save();
            } else {
              // Tidak ada perubahan field utama → buat log baru khusus relasi.
              activity()
                ->performedOn($sppd)
                ->event('updated')
                ->withChanges(['old' => $relOld, 'attributes' => $relNew])
                ->log('SPPD ' . ($sppd->document_number ?: '#' . $sppd->id) . ' diperbarui');
            }
          }
        } else {
          $attachmentPath = null;
          if ($this->attachment) {
            $attachmentPath = app(ImageCompressor::class)->storeWithOriginalName($this->attachment, DocumentFolder::path('dokumen-pendukung'));
          }

          $sppd = SppdRequest::create([
            'user_id' => $this->user_id,
            'creator_id' => Auth::id(),
            'department_id' => $this->department_id,
            'budget_id' => $this->budget_id,
            'category_id' => $this->category_id,
            'purpose' => $this->purpose,
            'problem' => $this->problem,
            'facts' => $this->facts,
            'analysis' => $this->analysis,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'transport_type' => $this->transport_type,
            'transport_name' => $this->transport_name,
            'departure_place' => $this->departure_place,
            'domain' => $this->domain,
            'counts_saturday' => $countsSaturday,
            'counts_sunday' => $countsSunday,
            'urgency' => $this->urgency,
            'sppd_date' => $this->sppd_date,
            'spt_date' => $this->spt_date,
            'status' => SppdStatus::IN_PROGRESS,
            'document_number' => $this->document_number,
            'travel_position' => $travelPosition,
            'attachment' => $attachmentPath,
          ] + $financeAttributes);

          $this->saveDestinations($sppd);

          // Save followers
          if (! empty($this->followers)) {
            foreach ($this->followers as $userId) {
              $sppd->followers()->create([
                'user_id' => $userId,
                'travel_position' => $followerPositions[$userId] ?? null,
              ]);
            }
          }

          // Generate approvals
          $workflowService = app(SppdWorkflowService::class);
          $success = $workflowService->generateApprovals($sppd);

          if (! $success) {
            throw new \Exception('Sistem belum memiliki aturan Workflow untuk instansi, peran pemohon, atau tujuan tersebut.');
          }
        }
      });

      // Dispatch notification
      if (isset($sppd)) {
        if ($this->sppd_id) {
          // Tahap pertama yang masih menunggu = yang sekarang giliran: pejabat yang meminta
          // revisi, atau tahap penanda tangan sebelumnya bila TTE-nya direset.
          $approval = $sppd->approvals()
            ->where('status', ApprovalStatus::PENDING)
            ->orderBy('step_order', 'asc')
            ->first();

          if ($approval) {
            $this->notifyApproverRevision($sppd, $approval);
          }

          return redirect()->route('sppd.show', $sppd)
            ->with('success', 'Perbaikan SPPD berhasil dikirim. Silakan menunggu proses persetujuan.');
        } else {
          $firstApproval = $sppd->approvals()
            ->orderBy('step_order', 'asc')
            ->where('status', ApprovalStatus::PENDING)
            ->first();

          if ($firstApproval) {
            $this->notifyApprover($sppd, $firstApproval);
          }

          return redirect()->route('sppd.show', $sppd)
            ->with('success', 'SPPD berhasil dibuat dan diajukan. Silakan menunggu proses persetujuan.');
        }
      }
    } catch (\Exception $e) {
      $this->toastError($e->getMessage());
      $this->showConfirmModal = false;
    }
  }

  /**
   * Jabatan perjalanan hanya diminta untuk SPPD Inspektorat (unit pemilik) pada perjalanan dalam
   * daerah; luar daerah memakai alur normal (lihat SppdDomain::usesTravelPositions).
   */
  private function usesTravelPositions(): bool
  {
    return (bool) $this->owner()?->usesManualNumbering()
      && SppdDomain::tryFrom($this->domain)?->usesTravelPositions() === true;
  }

  /**
   * Jabatan perjalanan pelaksana dan tiap pengikut harus dari SppdFollower::TRAVEL_POSITIONS
   * (menentukan urutan di SPT). Error ditaruh pada pilihan masing-masing di modal konfirmasi.
   *
   * @return list<string> nama pegawai yang jabatannya belum dipilih / tidak dikenal
   */
  private function missingTravelPositions(User $pelaksana): array
  {
    $followerNames = User::whereIn('id', $this->followers)->pluck('name', 'id');

    $fields = ['travel_position' => [$pelaksana->name, 'Jabatan pelaksana', $this->travel_position]];
    foreach ($this->followers as $fId) {
      $fields["follower_positions.{$fId}"] = [
        $followerNames[$fId] ?? "#{$fId}",
        'Jabatan pengikut',
        (string) ($this->follower_positions[$fId] ?? ''),
      ];
    }

    $this->resetErrorBag(array_keys($fields));

    $missing = [];
    foreach ($fields as $key => [$name, $label, $jabatan]) {
      if (! in_array($jabatan, SppdFollower::TRAVEL_POSITIONS, true)) {
        $this->addError($key, $jabatan === '' ? "{$label} harus dipilih." : "{$label} tidak dikenal.");
        $missing[] = trim($name);
      }
    }

    return $missing;
  }

  /**
   * Pratinjau alur: susunan pejabat yang sudah tetap untuk SPPD yang diperbaiki,
   * atau simulasi untuk pengajuan baru (selalu lengkap, lihat mount).
   */
  protected function workflowSteps(User $pelaksana): array
  {
    if ($this->sppd_id) {
      return SppdApproval::with('approver')
        ->where('sppd_request_id', $this->sppd_id)
        ->orderBy('step_order')
        ->get()
        ->map(fn (SppdApproval $approval) => [
          'index'         => $approval->step_order,
          'role_label'    => $approval->role_label,
          'approver_name' => $approval->approver?->name ?? '-',
          'status'        => 'found',
          'candidates'    => [],
          'signs_spt'     => (bool) $approval->signs_spt,
          'signs_sppd'    => (bool) $approval->signs_sppd,
        ])
        ->all();
    }

    return app(SppdWorkflowService::class)->simulateApprovals($pelaksana, $this->domain);
  }

  /** Simpan baris tujuan sesuai domain perjalanan. */
  protected function saveDestinations(SppdRequest $sppd): void
  {
    foreach ($this->destinations as $dest) {
      if ($this->domain === 'dalam_daerah') {
        // Dalam daerah selalu bertujuan di tempat kedudukan (provinsi & kota induk).
        $sultra = Province::where('name', config('sppd.default_province_name'))->first();
        $kendari = Regency::where('name', 'LIKE', '%' . config('sppd.home_base_regency_keyword') . '%')->where('province_id', $sultra?->id)->first();

        $sppd->destinations()->create([
          'address' => $dest['address_only'],
          'province_id' => $sultra?->id,
          'regency_id' => $kendari?->id,
        ]);
      } elseif ($this->domain === 'luar_negeri') {
        $sppd->destinations()->create([
          'country' => $dest['country'] ?? null,
          'city' => $dest['city'] ?? null,
          'address' => $dest['address'] ?? null,
        ]);
      } else {
        $sppd->destinations()->create([
          'province_id' => $dest['province_id'] ?? null,
          'regency_id' => $dest['regency_id'] ?? null,
          'address' => $dest['address'] ?? null,
        ]);
      }
    }
  }

  protected function queueDownMessage(): string
  {
    return 'Pengajuan ditolak: layanan antrian (queue worker) sedang tidak berjalan, '
      . 'sehingga notifikasi ke pejabat tidak dapat dikirim. Hubungi administrator sistem '
      . 'dan coba lagi setelah layanan aktif.';
  }

  protected function notifyApprover(SppdRequest $sppd, $approval): void
  {
    app(ApproverNotifier::class)->notifyNewRequest($sppd, $approval);
  }

  protected function notifyApproverRevision(SppdRequest $sppd, $approval): void
  {
    app(ApproverNotifier::class)->notifyRevision($sppd, $approval);
  }

  /**
   * DPA tahun berjalan yang bisa dibebani. Mengikuti zona data unit pemilik SPPD (unit pelaksana, atau
   * unit kerja pembuat bila pelaksana dari luar), bukan department akun yang login: akun admin OPD
   * induk bisa mengakses banyak department, sehingga scoping berdasarkan root zona unit pemilik.
   */
  private function budgetQuery(): \Illuminate\Database\Eloquent\Builder
  {
    $query = Budget::with('department')->where('year', now()->year);
    $owner = $this->owner();
    if ($owner) {
      $query->whereIn('department_id', $owner->getScopeRootDepartment()->getScopedRelatedIds());
    } else {
      $query->whereRaw('1 = 0');
    }

    return $query;
  }

  /** Calon pengikut: pegawai aktif sezona yang bukan akun administratif, sesuai status DPRD pelaksana. */
  private function followerCandidatesQuery(User $pelaksana): \Illuminate\Database\Eloquent\Builder
  {
    $userQuery = User::where('is_active', true)
      // Akun administratif (super_admin & admin_opd) bukan pengikut perjalanan.
      ->whereDoesntHave('roles', function ($q) {
        $q->whereIn('name', ['super_admin', 'admin_opd']);
      });
    if (Auth::user()->hasRole('super_admin')) {
      // Pengikut harus sesuai zona data unit pemilik SPPD (= unit pelaksana untuk SPPD buatan Super Admin).
      $owner = $this->owner();
      if ($owner) {
        $userQuery->whereIn('department_id', $owner->getScopeRootDepartment()->getScopedRelatedIds());
      } else {
        $userQuery->where('department_id', $pelaksana->department_id);
      }
    } else {
      $dept = Auth::user()->department;
      if ($dept) {
        $userQuery->whereIn('department_id', $dept->getScopedRelatedIds());
      } else {
        $userQuery->where('department_id', Auth::user()->department_id);
      }
    }

    return $this->dprdMatching($userQuery, $pelaksana);
  }

  /**
   * Cocokkan status DPRD pengikut dengan pelaksana: pelaksana anggota DPRD hanya boleh
   * mengikutsertakan sesama anggota DPRD, dan sebaliknya.
   */
  private function dprdMatching(\Illuminate\Database\Eloquent\Builder $userQuery, User $pelaksana): \Illuminate\Database\Eloquent\Builder
  {
    $dprdMember = fn ($q) => $q->whereHas('roles', fn ($r) => $r->whereIn('name', User::DPRD_ROLES));

    return $pelaksana->isDprdMember() ? $userQuery->where($dprdMember) : $userQuery->whereNot($dprdMember);
  }

  /**
   * Calon pengikut tab Luar unit kerja / OPD (SppdParticipants::external, tanpa anggota DPRD); Super Admin:
   * pegawai di luar zona data unit pemilik SPPD. Pelaksana anggota DPRD hanya boleh diikuti sesama anggota
   * DPRD, jadi tab ini kosong baginya.
   */
  private function followerExternalQuery(User $pelaksana): \Illuminate\Database\Eloquent\Builder
  {
    $participants = app(SppdParticipants::class);
    $owner = $this->owner();
    $query = Auth::user()->hasRole('super_admin') && $owner
      ? $participants->outside($owner->dataZoneIds())
      : $participants->external(Auth::user());

    return $pelaksana->isDprdMember() ? $query->whereRaw('1 = 0') : $query;
  }

  /**
   * Tombol "Isi Data Uji" (khusus APP_ENV local/development): sekali klik mengisi seluruh
   * formulir dengan data realistis sesuai domain, memakai data master asli dan tanggal yang
   * tidak bentrok. Lampiran tidak diisi (opsional).
   */
  public function fillDemoData(): void
  {
    abort_unless(SppdDemoData::enabled(), 404);

    // Konteks unit pemilik (Inspektorat, DPA) untuk pelaksana luar unit kerja.
    $pelaksana = $this->applicant();
    $candidates = $this->followerCandidatesQuery($pelaksana)
      ->whereKeyNot($pelaksana->id)
      ->inRandomOrder()
      ->limit(20)
      ->get();

    $data = (new SppdDemoData($pelaksana, SppdDomain::from($this->domain), $this->counts_saturday, $this->counts_sunday))
      ->make($this->budgetQuery()->get(), $candidates, ! $this->allowsClashingTrips(), $this->sppd_id);

    foreach ($data as $property => $value) {
      $this->{$property} = $value;
    }

    $this->resetValidation();
  }

  public function render()
  {
    $pelaksana = User::with('department.parent.parent.parent')->findOrFail($this->user_id);

    $this->authorizeOwner();

    $budgets = $this->budgetQuery()->get();

    $categories = SppdCategory::all();

    // Tab Unit kerja saya: tampilkan default 100 pegawai; selebihnya dicari lewat pencarian. Tab Luar
    // unit kerja mencakup pegawai seluruh kota, jadi baru dicari setelah beberapa huruf.
    $participants = app(SppdParticipants::class);
    $canPickExternal = $this->showsFollowerTabs();
    $externalTab = $canPickExternal && $this->followerTab === 'luar';
    // Super Admin tidak punya unit kerja sendiri: tab pertamanya instansi pelaksana (unit pemilik SPPD).
    $internalTabLabel = Auth::user()->hasRole('super_admin') ? 'Instansi pelaksana' : 'Unit kerja saya';
    $outsideHint = Auth::user()->hasRole('super_admin') ? 'di luar instansi pelaksana' : 'di luar unit kerja Anda';
    $term = trim($this->searchFollower);
    $needsSearch = $externalTab && mb_strlen($term) < SppdParticipants::EXTERNAL_MIN_SEARCH;
    $users = $needsSearch
      ? collect()
      : $participants->search($externalTab ? $this->followerExternalQuery($pelaksana) : $this->followerCandidatesQuery($pelaksana), $term)
        ->with(['roles', 'department.parent.parent.parent'])->orderBy('name')->limit(100)->get();

    // Pengikut yang sudah dipilih dimuat terpisah (jumlahnya kecil) dan selalu tampil paling
    // atas daftar, juga saat tidak cocok dengan pencarian, agar terlihat siapa saja yang ikut.
    $selectedFollowerUsers = $this->followers
      ? User::with(['roles', 'department.parent.parent.parent'])->whereIn('id', $this->followers)->orderBy('name')->get()
      : collect();
    $users = $selectedFollowerUsers
      ->concat($users->whereNotIn('id', $selectedFollowerUsers->pluck('id')))
      ->reject(fn (User $u) => $u->id === $pelaksana->id)
      ->values();

    // Asal instansi pegawai dari luar unit kerja pembuat (pelaksana & pengikut).
    $origins = $users->concat([$pelaksana])
      ->filter(fn (User $u) => $this->isOutsideFollowerUnit($u))
      ->mapWithKeys(fn (User $u) => [$u->id => $u->originLabel()])
      ->all();

    $provinces = Province::orderBy('name')->get();
    $countries = Country::selectOptions();

    // Pegawai yang tanggalnya bentrok dengan SPPD lain, di OPD mana pun, tidak bisa dipilih sebagai
    // pengikut, kecuali di SPPD Inspektorat (bentrok tanggal tidak berlaku).
    $period = $this->travelPeriod();
    $checksClash = $period && ! $this->allowsClashingTrips();
    $busyFollowers = $checksClash ? SppdRequest::clashingForUsers($users, $period[0], $period[1], $this->sppd_id) : [];

    // SPPD aktif lain tiap calon pengikut yang tidak bentrok: hanya keterangan, tetap bisa dipilih.
    // Keterangan ini & SPPD lain pelaksana (di bawah) hanya acuan menghindari bentrok, jadi
    // tidak ditampilkan di SPPD Inspektorat yang tidak dicek bentrok.
    $allowsClashingTrips = $this->allowsClashingTrips();
    $followerTrips = $allowsClashingTrips ? [] : SppdRequest::activeForUsers($users, $this->sppd_id);

    // Tanggal yang terpakai SPPD lain pelaksana/pengikut: dinonaktifkan di kalender.
    $blockedDates = $this->blockedRanges();

    // SPPD aktif lain milik pelaksana: acuan memilih tanggal yang tidak bentrok.
    $otherTrips = $allowsClashingTrips
      ? collect()
      : SppdRequest::activeForUsers(collect([$pelaksana]), $this->sppd_id)[$pelaksana->id] ?? collect();
    // Penanda "(bentrok)" merah hanya bila bentrok memang ditolak (bukan SPPD Inspektorat).
    $clashingTripIds = $checksClash
      ? $otherTrips->filter(fn (SppdRequest $trip) => $trip->start_date->lte($period[1]) && $trip->end_date->gte($period[0]))->pluck('id')->all()
      : [];

    $steps = $this->workflowSteps($this->applicant());

    $owner = $this->owner();
    $isInspektorat = (bool) $owner?->usesManualNumbering();
    $usesTravelPositions = $this->usesTravelPositions();
    // Pelaksana dari luar unit kerja: unit pemilik yang menanggung anggaran, kop surat, dan alur.
    $hostName = $owner && $owner->id !== $pelaksana->department_id ? $owner->name : null;

    // Edit Perbaikan: catatan revisi ditampilkan di atas form.
    $editingSppd = $this->sppd_id ? SppdRequest::with(['reviser', 'approvals'])->find($this->sppd_id) : null;

    // Hari yang tidak dihitung & tidak bisa dipilih di kalender (dalam daerah: Sabtu/Minggu yang tidak dicentang).
    $offDays = $this->offDays();

    return view('livewire.sppd.create-details', compact(
      'pelaksana',
      'offDays',
      'budgets',
      'categories',
      'users',
      'provinces',
      'countries',
      'steps',
      'selectedFollowerUsers',
      'busyFollowers',
      'followerTrips',
      'otherTrips',
      'clashingTripIds',
      'blockedDates',
      'isInspektorat',
      'usesTravelPositions',
      'editingSppd',
      'canPickExternal',
      'externalTab',
      'internalTabLabel',
      'outsideHint',
      'needsSearch',
      'origins',
      'hostName'
    ))->title('Detail Perjalanan Dinas');
  }

}
