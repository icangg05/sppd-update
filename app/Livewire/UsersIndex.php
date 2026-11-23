<?php

namespace App\Livewire;

use App\Livewire\Concerns\InteractsWithToast;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class UsersIndex extends Component
{
  use WithPagination;
  use InteractsWithToast;

  #[Url(keep: true)]
  public string $search = '';

  #[Url(keep: true)]
  public string $type = '';

  #[Url(keep: true)]
  public string $department_id = '';

  #[Url(keep: true)]
  public string $position_id = '';

  #[Url(keep: true)]
  public string $rank_id = '';

  #[Url(keep: true)]
  public string $role = '';

  #[Url(keep: true)]
  public string $partai = '';

  /** Jenis daftar (?type=): '' = Pegawai, 'dprd' = Anggota DPRD, 'kepala_daerah' = Walikota & Wakil Walikota. */
  public const TYPE_DPRD = 'dprd';
  public const TYPE_KEPALA_DAERAH = 'kepala_daerah';

  public function isDprd(): bool
  {
    return $this->type === self::TYPE_DPRD;
  }

  public function isKepalaDaerah(): bool
  {
    return $this->type === self::TYPE_KEPALA_DAERAH;
  }

  /** Teks halaman sesuai jenis daftar (judul, label tombol, kata benda pada keadaan kosong). */
  public function listLabels(): array
  {
    return match (true) {
      $this->isDprd() => [
        'eyebrow' => 'Keanggotaan DPRD',
        'title' => 'Data Anggota DPRD',
        'subtitle' => 'Kelola data anggota DPRD dan hak akses pengguna sistem',
        'noun' => 'anggota DPRD',
        'add' => 'Tambah Anggota DPRD',
        'icon' => 'fa-landmark-dome',
      ],
      $this->isKepalaDaerah() => [
        'eyebrow' => 'Kepala Daerah',
        'title' => 'Data Walikota & Wakil Walikota',
        'subtitle' => 'Kelola data Walikota dan Wakil Walikota beserta hak akses pengguna sistem',
        'noun' => 'Walikota / Wakil Walikota',
        'add' => 'Tambah Walikota / Wakil',
        'icon' => 'fa-landmark',
      ],
      default => [
        'eyebrow' => 'Manajemen Kepegawaian',
        'title' => 'Data Pegawai',
        'subtitle' => 'Kelola data pegawai dan hak akses pengguna sistem',
        'noun' => 'pegawai',
        'add' => 'Tambah Pegawai',
        'icon' => 'fa-users-gear',
      ],
    };
  }

  public function searchPlaceholder(): string
  {
    return $this->isDprd()
      ? 'Cari nama, NIP, NIK, username, jabatan, role, atau partai...'
      : 'Cari nama, NIP, NIK, username, jabatan, atau role...';
  }

  public function updatedSearch(): void
  {
    $this->resetPage();
  }

  public function updatedDepartmentId(): void
  {
    $this->resetPage();
  }

  public function updatedPositionId(): void
  {
    $this->resetPage();
  }

  public function updatedRankId(): void
  {
    $this->resetPage();
  }

  public function updatedRole(): void
  {
    $this->resetPage();
  }

  public function updatedPartai(): void
  {
    $this->resetPage();
  }

  /** Setelah Walikota / Wakil diganti: render ulang daftar (pejabat lama pindah ke daftar Pegawai). */
  #[On('kepala-daerah-replaced')]
  public function refreshAfterReplace(): void
  {
    $this->resetPage();
  }

  public function resetFilters(): void
  {
    $this->search = '';
    $this->department_id = '';
    $this->position_id = '';
    $this->rank_id = '';
    $this->role = '';
    $this->partai = '';
    $this->resetPage();
  }

  // Konfirmasi aktifkan / nonaktifkan pegawai
  public bool $showToggleModal = false;
  public ?int $togglingId = null;
  public ?string $togglingName = null;
  public bool $togglingIsActive = false;

  public function confirmToggleActive(int $id): void
  {
    $user = $this->scopedUser($id);

    if ($user->is_active && $this->isSoleUnitAdmin($user)) {
      $this->toastError("{$user->name} adalah satu-satunya Admin OPD aktif di unit kerjanya, jadi tidak dapat dinonaktifkan.");
      return;
    }

    $this->togglingId       = $user->id;
    $this->togglingName     = $user->name;
    $this->togglingIsActive = $user->is_active;
    $this->showToggleModal  = true;
  }

  public function closeToggleModal(): void
  {
    $this->showToggleModal  = false;
    $this->togglingId       = null;
    $this->togglingName     = null;
    $this->togglingIsActive = false;
  }

  public function toggleActive(int $id): void
  {
    $user = $this->scopedUser($id);

    if ($user->is_active && $this->isSoleUnitAdmin($user)) {
      $this->closeToggleModal();
      $this->toastError("{$user->name} adalah satu-satunya Admin OPD aktif di unit kerjanya, jadi tidak dapat dinonaktifkan.");
      return;
    }

    $user->update(['is_active' => ! $user->is_active]);
    $status = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';

    $this->closeToggleModal();
    $this->toastSuccess("Pegawai {$user->name} berhasil {$status}.");
  }

  /** Pegawai dalam lingkup daftar ini (instansi admin, tanpa Super Admin); 404 bila di luar. */
  private function scopedUser(int $id): User
  {
    $query = User::query();
    $this->applyUserScope($query);

    return $query->findOrFail($id);
  }

  /**
   * ID Admin OPD yang tidak boleh dihapus atau dinonaktifkan karena tidak ada Admin OPD
   * aktif lain di unit kerjanya, agar unit itu tetap punya admin.
   *
   * @param  Collection<int, User>  $users
   * @return array<int, int>
   */
  private function soleUnitAdminIds(Collection $users): array
  {
    $admins = $users->filter(fn (User $u) => $u->hasRole('admin_opd'));
    if ($admins->isEmpty()) {
      return [];
    }

    $activeCounts = User::role('admin_opd')
      ->where('is_active', true)
      ->whereIn('department_id', $admins->pluck('department_id')->filter()->unique())
      ->selectRaw('department_id, COUNT(*) as total')
      ->groupBy('department_id')
      ->pluck('total', 'department_id');

    return $admins
      ->filter(fn (User $u) => ($activeCounts[$u->department_id] ?? 0) - ($u->is_active ? 1 : 0) <= 0)
      ->pluck('id')
      ->values()
      ->all();
  }

  private function isSoleUnitAdmin(User $user): bool
  {
    return $this->soleUnitAdminIds(collect([$user])) !== [];
  }

  // Konfirmasi buka blokir login
  public bool $showUnblockModal = false;
  public ?int $unblockingId = null;
  public ?string $unblockingName = null;

  public function confirmUnblock(int $id): void
  {
    abort_unless(auth()->user()->hasRole('super_admin'), 403);

    $user = User::findOrFail($id);

    $this->unblockingId     = $user->id;
    $this->unblockingName   = $user->name;
    $this->showUnblockModal = true;
  }

  public function closeUnblockModal(): void
  {
    $this->showUnblockModal = false;
    $this->unblockingId     = null;
    $this->unblockingName   = null;
  }

  /** Buka blokir login pegawai yang terblokir karena berulang kali salah password. */
  public function unblockLogin(int $id): void
  {
    abort_unless(auth()->user()->hasRole('super_admin'), 403);

    $user = User::findOrFail($id);
    $user->resetLoginAttempts();

    activity('auth')
      ->performedOn($user)
      ->log("Blokir login akun {$user->username} dibuka");

    $this->closeUnblockModal();
    $this->toastSuccess("Blokir login {$user->name} berhasil dibuka.");
  }

  // Konfirmasi hapus pegawai
  public bool $showDeleteModal = false;
  public ?int $deletingId = null;
  public ?string $deletingName = null;

  public function confirmDelete(int $id): void
  {
    $user = $this->scopedUser($id);

    if ($this->isSoleUnitAdmin($user)) {
      $this->toastError("{$user->name} adalah satu-satunya Admin OPD aktif di unit kerjanya, jadi tidak dapat dihapus.");
      return;
    }

    $this->deletingId      = $user->id;
    $this->deletingName    = $user->name;
    $this->showDeleteModal = true;
  }

  public function closeDeleteModal(): void
  {
    $this->showDeleteModal = false;
    $this->deletingId      = null;
    $this->deletingName    = null;
  }

  public function deleteUser(int $id): void
  {
    $user = $this->scopedUser($id);
    $name = $user->name;

    $this->closeDeleteModal();

    if ($this->isSoleUnitAdmin($user)) {
      $this->toastError("{$name} adalah satu-satunya Admin OPD aktif di unit kerjanya, jadi tidak dapat dihapus.");
      return;
    }

    try {
      $user->delete();
    } catch (\Throwable $e) {
      $this->toastError("Pegawai {$name} tidak dapat dihapus karena masih terkait dengan data lain.");
      return;
    }

    $this->toastSuccess("Pegawai {$name} berhasil dihapus.");
  }

  private function getHierarchicalDepartments(): array
  {
    $user = auth()->user();

    // Batas zona data untuk admin OPD (null = tanpa batas, super admin).
    $allowedIds = null;

    if ($user->hasRole('super_admin')) {
      $roots = Department::whereNull('parent_id')->treeOrder()->get();
    } else {
      // Admin OPD hanya melihat departemennya + turunan dalam zona datanya
      $dept       = $user->department;
      $roots      = $dept ? Department::where('id', $dept->id)->get() : collect();
      $allowedIds = $dept?->getScopedRelatedIds();
    }

    $list = [];
    foreach ($roots as $root) {
      $this->flattenDepartment($root, 0, $list, $allowedIds);
    }

    return $list;
  }

  private function flattenDepartment($dept, $level, &$list, $allowedIds = null): void
  {
    if ($allowedIds !== null && ! $allowedIds->contains($dept->id)) {
      return;
    }

    $dept->display_name = str_repeat('— ', $level) . $dept->name;
    $list[]             = $dept;

    foreach ($dept->children()->treeOrder()->get() as $child) {
      $this->flattenDepartment($child, $level + 1, $list, $allowedIds);
    }
  }

  /**
   * Batasan dasar daftar: kecualikan super_admin, batasi lingkup instansi
   * (non super admin), dan pisahkan konteks halaman DPRD vs pegawai biasa.
   * Dipakai bersama oleh query utama & penyusunan daftar role yang tersedia.
   */
  private function applyUserScope(Builder $query): void
  {
    // Akun super_admin tidak ditampilkan di daftar pegawai.
    $query->whereDoesntHave('roles', fn($r) => $r->where('name', 'super_admin'));

    // Filter berdasarkan instansi user jika bukan super admin
    // Termasuk semua pegawai di sub-department (bidang/subbidang)
    if (! auth()->user()->hasRole('super_admin')) {
      $dept = auth()->user()->department;
      if ($dept) {
        $query->whereIn('department_id', $dept->getScopedRelatedIds());
      } else {
        $query->where('department_id', auth()->user()->department_id);
      }
    }

    // Pisahkan konteks halaman: anggota DPRD, Walikota & Wakil Walikota, atau pegawai biasa.
    // Walikota & Wakil Walikota hanya tampil di menunya sendiri, tidak di daftar Pegawai.
    if ($this->isDprd()) {
      $query->where(function ($q) {
        $q->whereHas('roles', fn($r) => $r->whereIn('name', User::DPRD_ROLES))
          ->orWhereNotNull('dprd_jabatan');
      });
    } elseif ($this->isKepalaDaerah()) {
      $query->whereHas('roles', fn($r) => $r->whereIn('name', User::KEPALA_DAERAH_ROLES));
    } else {
      $query->where(function ($q) {
        $q->whereDoesntHave('roles', fn($r) => $r->whereIn('name', [...User::DPRD_ROLES, ...User::KEPALA_DAERAH_ROLES]))
          ->whereNull('dprd_jabatan');
      });
    }
  }

  public function render()
  {
    $query = User::with(['department', 'rank', 'position', 'roles']);
    $this->applyUserScope($query);

    // Filter tambahan berdasarkan role yang dipilih (menyaring di dalam konteks halaman).
    if ($this->role !== '') {
      $query->whereHas('roles', fn($r) => $r->where('name', $this->role));
    }

    if ($this->search !== '') {
      $s = $this->search;
      $isDprd = $this->isDprd();
      $query->where(function ($q) use ($s, $isDprd) {
        // Cari nama, NIP, NIK, username & role (cocokkan label maupun nama teknis role)
        $q->where('name', 'like', "%{$s}%")
          ->orWhere('nip', 'like', "%{$s}%")
          ->orWhere('nik', 'like', "%{$s}%")
          ->orWhere('username', 'like', "%{$s}%")
          ->orWhereHas('roles', fn($r) => $r->where('label', 'like', "%{$s}%")
            ->orWhere('name', 'like', "%{$s}%"));

        if ($isDprd) {
          // Jabatan DPRD disimpan di dprd_jabatan; sertakan pencarian partai
          $q->orWhere('dprd_jabatan', 'like', "%{$s}%")
            ->orWhere('partai', 'like', "%{$s}%");
        } else {
          // Jabatan pegawai biasa berasal dari relasi position
          $q->orWhereHas('position', fn($p) => $p->where('name', 'like', "%{$s}%"));
        }
      });
    }

    // Halaman Walikota & Wakil tanpa filter instansi: abaikan nilai lama yang terbawa di URL.
    if ($this->department_id !== '' && auth()->user()->hasRole('super_admin') && ! $this->isKepalaDaerah()) {
      $query->where('department_id', $this->department_id);
    }

    // Filter berdasarkan jabatan (dipakai dari halaman Kelola Data Jabatan).
    // ID di URL berbentuk hashids, jadi perlu di-decode dulu.
    $positionId = \App\Models\Position::decodeHashid($this->position_id);
    if ($positionId !== null) {
      $query->where('position_id', $positionId);
    }

    // Filter berdasarkan pangkat (dipakai dari halaman Kelola Data Pangkat).
    $rankId = \App\Models\Rank::decodeHashid($this->rank_id);
    if ($rankId !== null) {
      $query->where('rank_id', $rankId);
    }

    // Untuk daftar DPRD, filter instansi diganti filter partai/fraksi.
    if ($this->isDprd() && $this->partai !== '') {
      $query->where('partai', $this->partai);
    }

    // Order by department from root to descendants, then by name
    $sortedDeptIds = Department::whereNull('parent_id')
      ->with('children')
      ->get()
      ->flatMap(function ($dept) {
        return $dept->getAllRelatedIds();
      })
      ->filter()
      ->unique()
      ->values()
      ->toArray();

    if (! empty($sortedDeptIds)) {
      // Cast ke integer secara defensif sebelum di-interpolasi ke raw SQL (cegah SQL injection).
      $idsString = implode(',', array_map('intval', $sortedDeptIds));
      $query->orderByRaw("FIELD(department_id, {$idsString}) = 0")
        ->orderByRaw("FIELD(department_id, {$idsString})");
    }

    $users = $query->orderBy('name')->paginate(25)->onEachSide(1);

    // Admin OPD tunggal di unit kerjanya: tombol hapus & nonaktifkan disembunyikan.
    $soleAdminIds = $this->soleUnitAdminIds($users->getCollection());

    // Build a depth map for department indentation — avoids N+1 by using in-memory lookup
    $allDepts     = Department::all()->keyBy('id');
    $deptDepthMap = $allDepts->mapWithKeys(function ($dept) use ($allDepts) {
      $depth   = 0;
      $current = $dept;
      while ($current->parent_id && $allDepts->has($current->parent_id)) {
        $depth++;
        $current = $allDepts->get($current->parent_id);
      }

      return [$dept->id => $depth];
    });

    $departments = $this->getHierarchicalDepartments();

    // Nama jabatan aktif (untuk indikator filter saat datang dari Data Jabatan).
    $activePosition = $positionId !== null
      ? \App\Models\Position::find($positionId)
      : null;

    // Nama pangkat aktif (untuk indikator filter saat datang dari Data Pangkat).
    $activeRank = $rankId !== null
      ? \App\Models\Rank::find($rankId)
      : null;

    // Role aktif (untuk indikator filter saat datang dari Kelola Role).
    $activeRole = $this->role !== ''
      ? \Spatie\Permission\Models\Role::where('name', $this->role)->first()
      : null;

    // Daftar partai/fraksi unik untuk filter searchable select pada daftar DPRD.
    $partaiList = $this->isDprd()
      ? User::whereNotNull('partai')->where('partai', '!=', '')->distinct()->orderBy('partai')->pluck('partai')
      : collect();

    // Role yang tersedia (dipakai user) pada konteks halaman ini & lingkup user —
    // untuk opsi filter searchable select role. Tenaga Mitra selalu ditawarkan di daftar
    // Pegawai (mode tersendiri di form Pegawai), walau belum ada yang terdaftar.
    $alwaysListedRoles = ($this->isDprd() || $this->isKepalaDaerah()) ? [] : [User::TENAGA_MITRA_ROLE];
    $availableRoles = \Spatie\Permission\Models\Role::query()
      ->where('name', '!=', 'super_admin')
      ->where(fn($q) => $q->whereHas('users', fn($u) => $this->applyUserScope($u))
        ->orWhereIn('name', $alwaysListedRoles))
      ->orderBy('label')
      ->get(['id', 'name', 'label']);

    // Unit acuan sebutan role di filter: unit yang difilter Super Admin, atau unit admin
    // sendiri (mis. di Rumah Sakit, Kepala OPD tampil "Direktur").
    $roleContext = auth()->user()->hasRole('super_admin')
      ? ($this->department_id !== '' ? Department::find($this->department_id) : null)
      : auth()->user()->department;

    return view('livewire.users-index', compact('users', 'departments', 'deptDepthMap', 'partaiList', 'availableRoles', 'activePosition', 'activeRank', 'activeRole', 'soleAdminIds', 'roleContext'))
      ->title($this->listLabels()['title']);
  }
}
