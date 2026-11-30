<?php

namespace App\Livewire\Sppd;

use App\Enums\ApprovalStatus;
use App\Enums\SppdDomain;
use App\Livewire\Concerns\InteractsWithToast;
use App\Models\Department;
use App\Models\HostedUser;
use App\Models\Position;
use App\Models\SppdApproval;
use App\Models\SppdRequest;
use App\Models\User;
use App\Services\SppdParticipants;
use App\Services\SppdWorkflowService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Vinkla\Hashids\Facades\Hashids;

#[Layout('layouts.app')]
class SppdCreate extends Component
{
  use InteractsWithToast;

  public ?int $user_id = null;
  public string $searchUser = '';
  /**
   * Tab daftar pelaksana: 'unit' (unit kerja saya) atau 'luar' (pegawai di luar unit kerja/OPD; SPPD-nya
   * memakai anggaran, kop surat, dan alur unit kerja pembuat, lihat SppdParticipants).
   */
  public string $pelaksanaTab = 'unit';
  public string $domain = 'dalam_daerah';
  public array $steps = [];
  public bool $hasHeader = false;
  public bool $isComplete = false;
  public string $errorMessage = '';
  public string $errorMessageRole = '';
  public array $userInfo = [];

  /** Memo unit pemilik per pelaksana selama satu request (lihat ownerDepartment). */
  private array $ownerCache = [];

  /**
   * Wizard Lengkapi Pejabat (per tahap, lewat tombol Lengkapi):
   * 1 pilih pegawai → 2 pilih/tambah jabatan (bila jabatannya belum sesuai) → 3 konfirmasi.
   * Wizard yang sama dipakai untuk mengganti pejabat yang sudah terisi (ikon edit).
   */
  public bool $showOfficialModal = false;
  public ?string $officialRole = null;
  /** Pejabat yang sedang diganti; null = melengkapi tahap kosong. */
  #[Locked]
  public ?int $officialReplaceId = null;
  public int $officialStep = 1;
  public string $officialSearch = '';
  public ?int $officialCandidateId = null;
  public ?int $officialPositionId = null;

  /**
   * Modal Pilih Pejabat tahap: pilihan disimpan sebagai atasan bawahan tahap itu agar
   * tidak perlu dipilih lagi.
   */
  public bool $showSupervisorModal = false;
  #[Locked]
  public ?string $supervisorRole = null;
  public string $supervisorSearch = '';
  public ?int $supervisorChoiceId = null;

  public function mount(): void
  {
    abort_unless(Auth::user()->can('sppd.create'), 403, 'Anda tidak memiliki izin untuk membuat SPPD.');

    // Kembali dari Tahap 2: pulihkan pilihan pelaksana & domain agar tetap terpilih.
    // user_id datang sebagai hashid (getRouteKey), jadi perlu di-decode dulu.
    if (in_array(request('domain'), SppdDomain::values(), true)) {
      $this->domain = request('domain');
    }
    if ($hashid = request('user_id')) {
      $decoded = Hashids::decode($hashid);
      if (! empty($decoded)) {
        $this->user_id = (int) $decoded[0];
        $restored = User::find($this->user_id);
        if ($restored && app(SppdParticipants::class)->isExternal(Auth::user(), $restored)) {
          $this->pelaksanaTab = 'luar';
        }
        $this->checkWorkflow();
      }
    }
  }

  public function updatedUserId(): void
  {
    $this->checkWorkflow();
  }

  public function setPelaksanaTab(string $tab): void
  {
    $this->pelaksanaTab = $tab === 'luar' && app(SppdParticipants::class)->canPickExternal(Auth::user()) ? 'luar' : 'unit';
    $this->searchUser = '';
  }

  public function selectUser(int $id): void
  {
    $this->user_id = $id;
    $this->checkWorkflow();
  }

  public function updatedDomain(): void
  {
    $this->checkWorkflow();
  }

  public function checkWorkflow(): void
  {
    $this->errorMessage = '';
    $this->errorMessageRole = '';
    $this->steps = [];
    $this->isComplete = false;
    $this->showOfficialModal = false;
    $this->showSupervisorModal = false;

    if (! $this->user_id) {
      return;
    }

    $user = User::with('department.parent')->find($this->user_id);
    if (! $user) {
      return;
    }

    $this->userInfo = [
      'name' => $user->name,
      'department' => $user->department?->name ?? 'Tanpa Unit Kerja',
      'role_label' => $user->primaryRoleLabel(),
    ];

    // Hanya pegawai dari tab Unit kerja saya / Luar unit kerja (user_id bisa diisi dari URL atau klien).
    $owner = $this->ownerDepartment($user);
    if (! $owner) {
      $this->errorMessage = 'Pegawai ini tidak dapat dipilih sebagai pelaksana.';
      return;
    }
    // Pelaksana luar unit kerja ditempatkan di unit pembuat: alur & kop surat unit pembuat yang berlaku.
    $user = HostedUser::forOwner($user, $owner);

    // SPPD aktif lain tidak menghalangi: bentrok tanggal baru dicek di Tahap 2 (lihat
    // SppdRequest::clashingForUsers), karena SPT/SPPD perlu dibuat jauh hari.

    // 1. Workflow dipilih dari tipe instansi, peran pemohon, dan wilayah tujuan.
    $workflowService = app(SppdWorkflowService::class);
    $this->steps = $workflowService->simulateApprovals($user, $this->domain);

    if (empty($this->steps)) {
      $this->errorMessage = 'Aturan alur untuk kategori ini belum dibuat oleh Administrator SPPD (Super Admin)';
      $this->errorMessageRole = $this->userInfo['role_label'];
      return;
    }

    // 2. Cek Kop Surat
    $this->hasHeader = (bool) ($owner->getInheritedLetterhead() && Str::contains($owner->getInheritedLetterhead(), '/'));

    // 3. Verifikasi Kelengkapan Pejabat: setiap tahap wajib punya pejabat pasti.
    $missing = collect($this->steps)->where('status', 'not_found');
    if ($missing->isNotEmpty()) {
      // Tahap eksternal (mis. Kepala Dinas Kesehatan) tidak punya tombol Lengkapi di sini.
      $internal = $missing->reject(fn (array $step) => $workflowService->isExternalStep($step['role']));
      $this->errorMessage = $internal->isNotEmpty()
        ? 'Ada pejabat struktural yang belum ditentukan dalam alur ini. Lengkapi lewat tombol pada tahap yang masih kosong.'
        : 'Pejabat ' . e($missing->first()['role_label']) . ' belum terdaftar di sistem. Hubungi Admin instansi tersebut atau Super Admin untuk melengkapinya di Data Pegawai.';
      return;
    }

    if (collect($this->steps)->contains('status', 'choose')) {
      $this->errorMessage = 'Ada tahap yang pejabatnya belum dipilih. Pilih lewat tombol pada tahap tersebut; pilihan disimpan untuk pengajuan berikutnya.';
      return;
    }

    if (! $this->hasHeader) {
      $this->errorMessage = 'Unit kerja ' . e($owner->name) . ' belum mengunggah <strong class="font-semibold">Kop Surat</strong> Resmi. Harap hubungi <strong class="font-semibold">Admin OPD</strong> Anda untuk melengkapi data dokumen.';
      return;
    }

    $this->isComplete = SppdWorkflowService::isComplete($this->steps);
  }

  /**
   * Modal pilih pejabat satu tahap: tahap yang belum dipilih, atau tahap terisi yang
   * role-nya bisa dijabat beberapa orang (Kabid, Asisten) untuk diganti pilihannya.
   */
  public function chooseStep(string $role): void
  {
    $service = app(SppdWorkflowService::class);
    $step = collect($this->steps)->firstWhere('role', $role);
    $selectable = $step && ($step['status'] === 'choose' || ($step['status'] === 'found' && $service->isReassignable($role)));
    if (! $selectable || ! $this->canManageDepartment($this->pelaksana()->department_id)) {
      return;
    }
    if (! $step['subordinate_id']) {
      $this->toastError('Lengkapi tahap sebelum ' . $step['role_label'] . ' terlebih dahulu.');
      return;
    }

    $this->resetSupervisorForm();
    $this->supervisorRole = $role;
    $this->supervisorChoiceId = $step['approver_id'];
    $this->showSupervisorModal = true;
  }

  public function pickSupervisor(int $id): void
  {
    $this->supervisorChoiceId = $id;
  }

  /** Simpan pejabat tahap sebagai atasan langsung bawahannya. */
  public function saveSupervisor(): void
  {
    $pelaksana = $this->pelaksana();
    if (! $this->canManageDepartment($pelaksana->department_id)) {
      $this->toastError('Pegawai berada di luar lingkup unit kerja Anda.');
      return;
    }
    if (! $this->supervisorChoiceId) {
      $this->toastError('Pilih salah satu pejabat terlebih dahulu.');
      return;
    }

    $service = app(SppdWorkflowService::class);
    try {
      $chosen = $service->chooseStepApprover($pelaksana, $this->domain, (string) $this->supervisorRole, $this->supervisorChoiceId);
      $this->toastSuccess("{$chosen->name} dipilih sebagai {$service->roleLabelIn((string) $this->supervisorRole, $pelaksana->department_id)}. Pilihan disimpan untuk pengajuan berikutnya.");
    } catch (\RuntimeException $e) {
      $this->toastError($e->getMessage());
      return;
    }

    $this->checkWorkflow();
  }

  private function resetSupervisorForm(): void
  {
    $this->reset(['supervisorSearch', 'supervisorChoiceId']);
  }

  /** Buka wizard untuk satu tahap yang pejabatnya belum ditemukan. */
  public function openOfficial(string $role): void
  {
    if (! collect($this->steps)->where('status', 'not_found')->contains('role', $role) || ! $this->canCompleteOfficial($role)) {
      return;
    }

    $this->startOfficialWizard($role, null);
  }

  /** Buka wizard untuk mengganti pejabat yang sudah mengisi suatu tahap. */
  public function replaceOfficial(string $role): void
  {
    $step = collect($this->steps)->where('status', 'found')->firstWhere('role', $role);
    if (! $step || ! $this->canReplaceOfficial($role, (int) $step['approver_id'])) {
      return;
    }

    $this->startOfficialWizard($role, (int) $step['approver_id']);
  }

  private function startOfficialWizard(string $role, ?int $replaceId): void
  {
    $this->showSupervisorModal = false;
    $this->reset(['officialSearch', 'officialCandidateId', 'officialPositionId']);
    $this->officialRole = $role;
    $this->officialReplaceId = $replaceId;
    $this->officialStep = 1;
    $this->showOfficialModal = true;
  }

  /** Langkah 1: pegawai dipilih. Jabatan yang sudah sesuai langsung ke konfirmasi. */
  public function pickOfficialCandidate(int $candidateId): void
  {
    $pelaksana = $this->pelaksana();
    $candidate = app(SppdWorkflowService::class)->officialCandidate((string) $this->officialRole, $pelaksana, $candidateId);
    if (! $candidate || ! $this->canManageDepartment(User::find($candidateId)?->department_id)) {
      $this->toastError('Pegawai tidak dapat dipilih untuk jabatan ini.');
      return;
    }

    $this->officialCandidateId = $candidateId;
    $this->officialPositionId = null;

    if ($candidate['fits']) {
      $this->officialStep = 3;
      return;
    }

    // Saran jabatan (jabatan pejabat lama, atau yang cocok dengan nama instansi) langsung terpilih.
    $suggested = collect(app(SppdWorkflowService::class)->officialPositions((string) $this->officialRole, $pelaksana, $candidateId, $this->officialReplaceId))
      ->firstWhere('suggested', true);
    $this->officialPositionId = $suggested['id'] ?? null;
    $this->officialStep = 2;
  }

  /** Langkah 2: pilih jabatan yang sudah ada. */
  public function chooseOfficialPosition(int $positionId): void
  {
    $position = collect(app(SppdWorkflowService::class)->officialPositions((string) $this->officialRole, $this->pelaksana(), (int) $this->officialCandidateId, $this->officialReplaceId))
      ->firstWhere('id', $positionId);
    if (! $position || $position['holder']) {
      return;
    }

    $this->officialPositionId = $positionId;
  }

  /**
   * Langkah 2: jabatan baru dari form Tambah Jabatan (sama dengan halaman Data Jabatan,
   * tingkatnya dikunci ke role tahap) langsung dipilih.
   */
  #[On('position-saved')]
  public function onPositionSaved(int $id, bool $created = false): void
  {
    if (! $created || ! $this->showOfficialModal || $this->officialStep !== 2) {
      return;
    }

    $this->chooseOfficialPosition($id);
    if ($this->officialPositionId !== $id) {
      $this->toastError('Jabatan "' . Position::find($id)?->name . '" sudah dijabat pegawai lain di unit ini.');
    }
  }

  /** Lanjut / kembali antar langkah wizard. */
  public function officialNext(): void
  {
    if ($this->officialStep === 2 && $this->officialPositionId) {
      $this->officialStep = 3;
    }
  }

  public function officialBack(): void
  {
    // Konfirmasi tanpa ganti jabatan (jabatan sudah sesuai) kembali ke daftar pegawai.
    $this->officialStep = $this->officialStep === 3 && $this->officialPositionId ? 2 : 1;
  }

  /**
   * Langkah 3: tetapkan pegawai (dan jabatannya bila diganti), lalu periksa ulang alur.
   * Aturan role mengikuti form Pegawai (lihat SppdWorkflowService::appointOfficial).
   */
  public function confirmOfficial(): void
  {
    $pelaksana = $this->pelaksana();
    $candidate = User::findOrFail((int) $this->officialCandidateId);

    if (! $this->canManageDepartment($pelaksana->department_id) || ! $this->canManageDepartment($candidate->department_id)) {
      $this->toastError('Pegawai berada di luar lingkup unit kerja Anda.');
      return;
    }

    $outgoing = $this->officialReplaceId ? User::find($this->officialReplaceId) : null;
    if ($this->officialReplaceId && ! $this->canReplaceOfficial((string) $this->officialRole, $this->officialReplaceId)) {
      $this->toastError('Pejabat ini berada di luar lingkup unit kerja Anda.');
      return;
    }

    $service = app(SppdWorkflowService::class);
    try {
      $appointed = $service->appointOfficial(Auth::user(), $pelaksana, $this->domain, (string) $this->officialRole, $candidate->id, $this->officialPositionId, $this->officialReplaceId);
    } catch (\RuntimeException $e) {
      $this->toastError($e->getMessage());
      return;
    }

    $label = $service->roleLabelIn((string) $this->officialRole, $pelaksana->department_id);
    $this->toastSuccess($outgoing
      ? "{$appointed->name} menggantikan {$outgoing->name} sebagai {$label}."
      : "{$appointed->name} ditetapkan sebagai {$label}.");
    $this->checkWorkflow();
  }

  /**
   * Pengguna boleh melengkapi tahap bila instansi asal calonnya dalam lingkupnya —
   * Sekda/Wali Kota hanya oleh Admin Sekretariat Daerah atau Super Admin.
   *
   * Menetapkan pejabat mengubah jabatan & role pegawai (data kepegawaian), jadi tetap
   * khusus Super Admin & Admin OPD walau pembuat SPPD lain (mis. Kasubid/Kasubag)
   * memegang sppd.create. Modal Tambah Jabatan di wizard ini pun dibatasi ke dua role itu.
   */
  private function canCompleteOfficial(string $role): bool
  {
    if (! Auth::user()->hasAnyRole(['super_admin', 'admin_opd'])) {
      return false;
    }

    $root = app(SppdWorkflowService::class)->officialPoolRoot($role, $this->pelaksana());

    return $root !== null && $this->canManageDepartment($root->id);
  }

  /** Mengganti pejabat: lingkupnya sama dengan melengkapi, dan pejabat lamanya juga dalam lingkup pengguna. */
  private function canReplaceOfficial(string $role, int $officialId): bool
  {
    return $this->canCompleteOfficial($role)
      && $this->canManageDepartment(User::find($officialId)?->department_id);
  }

  /** Pelaksana dalam konteks SPPD: pegawai luar unit kerja ditempatkan di unit pembuat (HostedUser). */
  private function pelaksana(): User
  {
    $user = User::with('department.parent')->findOrFail($this->user_id);

    return HostedUser::forOwner($user, $this->ownerDepartment($user));
  }

  /** Unit pemilik SPPD bila pegawai ini pelaksananya, atau null bila tidak bisa dipilih (SppdParticipants). */
  private function ownerDepartment(User $user): ?Department
  {
    if (! array_key_exists($user->id, $this->ownerCache)) {
      $this->ownerCache[$user->id] = app(SppdParticipants::class)->ownerDepartmentFor(Auth::user(), $user);
    }

    return $this->ownerCache[$user->id];
  }

  /** Super Admin mengelola semua unit; pembuat SPPD lain hanya unit dalam lingkupnya. */
  private function canManageDepartment(?int $departmentId): bool
  {
    $actor = Auth::user();
    if ($actor->hasRole('super_admin')) {
      return true;
    }

    $dept = $actor->department;

    return $dept
      ? $dept->getScopedRelatedIds()->contains($departmentId)
      : $departmentId === $actor->department_id;
  }

  public function submit()
  {
    $this->validate([
      'user_id' => 'required|exists:users,id',
      'domain' => 'required|in:' . implode(',', SppdDomain::values()),
    ]);

    if (! $this->isComplete) {
      return;
    }

    return $this->redirect(
      route('sppd.create.details', [
        'user_id' => $this->user_id,
        'domain' => $this->domain,
      ]),
      navigate: true
    );
  }

  public function render()
  {
    $participants = app(SppdParticipants::class);
    $canPickExternal = $participants->canPickExternal(Auth::user());
    $externalTab = $canPickExternal && $this->pelaksanaTab === 'luar';
    $term = trim($this->searchUser);
    // Tab Luar unit kerja mencakup pegawai seluruh kota: baru dicari setelah beberapa huruf.
    $needsSearch = $externalTab && mb_strlen($term) < SppdParticipants::EXTERNAL_MIN_SEARCH;

    $limit = 25;
    if ($needsSearch) {
      $users = collect();
    } else {
      // Tenaga Mitra boleh jadi pelaksana (alur khusus Tenaga Mitra, atau alur Staf; lihat SppdWorkflowService::findWorkflow).
      $query = $externalTab ? $participants->external(Auth::user()) : $participants->internal(Auth::user());
      // position + roles + rantai induk unit: untuk keterangan jabatan (User::jabatanLabel) tanpa query per baris.
      $users = $participants->search($query, $term)
        ->with(['roles', 'position', 'department.parent.parent.parent'])->orderBy('name')->limit($limit + 1)->get();
    }
    $usersHasMore = $users->count() > $limit;
    $users = $users->take($limit);

    // Pegawai terpilih untuk ditampilkan di trigger (tetap tampil walau di luar hasil pencarian).
    $selectedUser = $this->user_id ? User::with(['roles', 'position', 'department.parent.parent.parent'])->find($this->user_id) : null;
    $owner = $selectedUser ? $this->ownerDepartment($selectedUser) : null;
    // Pelaksana dalam konteks SPPD (pegawai luar unit kerja ditempatkan di unit pembuat).
    $applicant = $selectedUser && $owner ? HostedUser::forOwner($selectedUser, $owner) : $selectedUser;
    $isHosted = $applicant instanceof HostedUser;

    $workflowService = app(SppdWorkflowService::class);
    $isSuperAdmin = Auth::user()->hasRole('super_admin');

    // Super Admin melihat pegawai seluruh instansi, dan tab Luar unit kerja berisi pegawai instansi lain:
    // tampilkan asal instansi induk & unit kerja.
    $userOrigins = $isSuperAdmin || $externalTab
      ? $users->mapWithKeys(fn (User $u) => [$u->id => $this->originOf($u)])->filter()->all()
      : [];
    $pelaksanaOrigin = ($isSuperAdmin || $isHosted) && $selectedUser ? $this->originOf($selectedUser) : null;

    // Data wizard Lengkapi Pejabat untuk langkah yang sedang tampil (hanya saat modal terbuka).
    $official = null;
    $wizardStep = $this->officialReplaceId
      ? collect($this->steps)->where('status', 'found')->where('role', $this->officialRole)->firstWhere('approver_id', $this->officialReplaceId)
      : collect($this->steps)->where('status', 'not_found')->firstWhere('role', $this->officialRole);
    if ($this->showOfficialModal && $applicant && $wizardStep) {
      $role = $wizardStep['role'];
      $candidate = $this->officialCandidateId
        ? $workflowService->officialCandidate($role, $applicant, $this->officialCandidateId)
        : null;
      $positions = $candidate && $this->officialStep >= 2
        ? $workflowService->officialPositions($role, $applicant, $candidate['id'], $this->officialReplaceId)
        : [];
      $outgoing = $this->officialReplaceId ? User::with(['position', 'department'])->find($this->officialReplaceId) : null;

      $official = [
        'role'       => $role,
        'label'      => $wizardStep['role_label'],
        'cityWide'   => in_array($role, SppdWorkflowService::CITY_WIDE_ROLES, true),
        'step'       => $candidate ? $this->officialStep : 1,
        'candidate'  => $candidate,
        'candidates' => $this->officialStep === 1 || ! $candidate
          ? $workflowService->officialCandidates($role, $applicant, $this->officialSearch)
          : [],
        'positions'  => $positions,
        'position'   => collect($positions)->firstWhere('id', $this->officialPositionId),
        // Pejabat lama: kembali menjadi Staf; jabatannya dilepas bila jabatan itu yang memberi role-nya.
        'outgoing'   => $outgoing ? [
          'name'     => $outgoing->name,
          'position' => $outgoing->position?->name,
          'released' => $workflowService->releasedPosition($outgoing, $role, $this->officialPositionId),
          'newRole'  => $workflowService->roleLabel($workflowService->releasedRole($role)),
          'pending'  => SppdApproval::where('approver_id', $outgoing->id)->where('status', ApprovalStatus::PENDING)->count(),
        ] : null,
      ];
    }

    // Tahap kosong yang bisa dilengkapi pengguna ini (selain itu tampil keterangan siapa yang mengatur).
    $completable = $selectedUser
      ? collect($this->steps)->where('status', 'not_found')->pluck('role')->unique()
        ->mapWithKeys(fn (string $role) => [$role => $this->canCompleteOfficial($role)])->all()
      : [];

    // Ikon edit di node terisi: Kabid/Asisten dipilih ulang, role tunggal (Sekretaris, Kepala, ...) diganti pejabatnya.
    $canManagePelaksana = $applicant && $owner && $this->canManageDepartment($applicant->department_id);
    $editActions = $selectedUser
      ? collect($this->steps)->where('status', 'found')->mapWithKeys(fn (array $step) => [$step['role'] => match (true) {
        $workflowService->isReassignable($step['role']) => $canManagePelaksana ? 'chooseStep' : null,
        $this->canReplaceOfficial($step['role'], (int) $step['approver_id']) => 'replaceOfficial',
        default => null,
      }])->all()
      : [];

    // SPPD aktif pelaksana (termasuk sebagai pengikut dan lewat akunnya di OPD lain) sebagai
    // acuan memilih tanggal yang tidak bentrok di Tahap 2. Tidak perlu untuk Inspektorat
    // karena SPPD-nya tidak dicek bentrok (Department::allowsClashingTrips).
    $activeTrips = $selectedUser && ! ($owner ?? $selectedUser->department)?->allowsClashingTrips()
      ? SppdRequest::activeForUsers(collect([$selectedUser]))[$selectedUser->id] ?? collect()
      : collect();

    $supervisorModal = $this->showSupervisorModal && $applicant
      ? $this->supervisorModalData($workflowService, $applicant)
      : null;

    return view('livewire.sppd.create', compact(
      'users', 'usersHasMore', 'selectedUser', 'isSuperAdmin', 'pelaksanaOrigin', 'userOrigins', 'official', 'completable',
      'editActions', 'canManagePelaksana', 'supervisorModal', 'activeTrips', 'canPickExternal', 'externalTab', 'needsSearch'
    ))->title('Buat SPPD Baru');
  }

  /**
   * Isi modal Pilih Pejabat tahap.
   *
   * @return array{title:string, intro:string, roleLabel:string, candidates:array, replace:?array, canManageEmployees:bool}
   */
  private function supervisorModalData(SppdWorkflowService $service, User $pelaksana): array
  {
    $term = mb_strtolower(trim($this->supervisorSearch));
    $matches = fn (array $row) => $term === '' || str_contains(mb_strtolower($row['name'] . ' ' . ($row['nip'] ?? '')), $term);
    $step = collect($this->steps)->firstWhere('role', $this->supervisorRole) ?? [];
    $subordinateName = $step['subordinate_name'] ?? $pelaksana->name;
    // Pejabatnya sendiri yang berganti: arahkan ke wizard Ganti Pejabat.
    $replace = ($step['status'] ?? null) === 'found' && $this->canReplaceOfficial((string) $this->supervisorRole, (int) $step['approver_id'])
      ? ['role' => $this->supervisorRole, 'name' => $step['approver_name']]
      : null;

    // Calon terdekat hasil penelusuran (tahap "choose") lebih dulu, lalu pemegang role yang sama di
    // unit lain se-struktur instansi (mis. Kabag Bagian lain di Setda).
    $candidates = collect(($step['status'] ?? null) === 'choose' ? $step['candidates'] : [])
      ->concat($service->stepCandidates((string) $this->supervisorRole, $pelaksana)
        ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'unit' => $u->department?->name, 'position' => $u->position?->name]))
      ->unique('id')
      ->values()
      ->all();

    return [
      'title'       => 'Pilih ' . ($step['role_label'] ?? 'pejabat'),
      'intro'       => 'Pejabat yang membawahi langsung ' . $subordinateName . '. Pilihan disimpan, jadi pengajuan berikutnya langsung memakai pejabat ini.',
      'roleLabel'   => $step['role_label'] ?? 'pejabat',
      'candidates'  => array_values(array_filter(array_map(fn (array $c) => $c + ['nip' => null, 'role_label' => $step['role_label'] ?? null], $candidates), $matches)),
      'replace'     => $replace,
      // Halaman Data Pegawai hanya untuk Super Admin & Admin OPD (middleware route master.*).
      'canManageEmployees' => Auth::user()->hasAnyRole(['super_admin', 'admin_opd']),
    ];
  }

  /**
   * Asal pegawai: instansi teratas (OPD, Setda, Kecamatan, Dinkes, ...) dan unit
   * kerjanya bila berbeda, mis. Dinas Kominfo › Bidang Penyelenggaraan e-Government.
   *
   * @return array{instansi:string, unit:?string}|null
   */
  private function originOf(User $user): ?array
  {
    $unit = $user->department;
    if (! $unit) {
      return null;
    }

    $top = $unit;
    while ($top->parent) {
      $top = $top->parent;
    }

    return ['instansi' => $top->name, 'unit' => $top->id !== $unit->id ? $unit->name : null];
  }
}
