<?php

namespace App\Livewire;

use App\Enums\DepartmentType;
use App\Livewire\Concerns\InteractsWithToast;
use App\Models\Department;
use App\Models\User;
use App\Services\AppSettings;
use App\Services\ImageCompressor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class DepartmentForm extends Component
{
  use InteractsWithToast;
  use WithFileUploads;

  public ?Department $department = null;
  public bool $isEdit = false;

  // Form fields
  public string $name = '';
  public string $code = '';
  public string $type = '';
  public $parent_id = '';
  public $letterhead = null;
  public $letterhead_second = null;
  public bool $can_view_children_data = true;

  public bool $isSuperAdmin = false;

  // Konfirmasi hapus kop surat (modal). Target: 'primary' | 'secondary'.
  public bool $showDeleteKopModal = false;
  public string $deleteKopTarget = '';

  public function mount(?Department $department = null): void
  {
    $this->isSuperAdmin = $this->currentUser()->hasRole('super_admin');

    if ($department && $department->exists) {
      $this->isEdit    = true;
      $this->department = $department;

      $this->name      = $department->name;
      $this->code      = $department->code ?? '';
      $this->type      = $department->type->value;
      $this->parent_id = $department->parent_id ?? '';
      $this->can_view_children_data = (bool) $department->can_view_children_data;

      $this->authorizeEdit();

      return;
    }

    // Menambah instansi/sub-unit hanya oleh Super Admin; Admin OPD cukup mengedit profilnya.
    abort_unless($this->isSuperAdmin, 403, 'Unit kerja baru hanya dapat ditambahkan oleh Super Admin.');

    // Default: buat OPD induk baru (tanpa induk). Tipe default OPD.
    $this->type = DepartmentType::OPD->value;
  }

  /**
   * Admin OPD hanya boleh mengedit instansinya sendiri atau unit di bawahnya.
   */
  private function authorizeEdit(): void
  {
    if ($this->isSuperAdmin) {
      return;
    }

    $dept = $this->currentUser()->department;
    $allowedIds = $dept ? $dept->getScopedRelatedIds() : collect([$this->currentUser()->department_id]);

    abort_unless($allowedIds->contains($this->department->id), 403, 'Anda tidak memiliki akses ke unit ini.');
  }

  /**
   * Susunan unit kerja (nama & induk) hanya diatur Super Admin. Admin OPD mengedit
   * profil unit dalam lingkupnya (kode & kop surat) tanpa memindah/me-rename.
   */
  public function isParentLocked(): bool
  {
    return $this->isEdit && ! $this->isSuperAdmin;
  }

  public function updatedParentId(): void
  {
    if ($this->isParentLocked()) {
      $this->parent_id = $this->department->parent_id ?? '';
      return;
    }

    if ($this->isRoot()) {
      if ($this->type === '') {
        $this->type = DepartmentType::OPD->value;
      }
    } else {
      $this->syncTypeFromParent();
    }
  }

  // Kop langsung divalidasi begitu terunggah (format & ukuran), tidak menunggu tombol Simpan.
  public function updatedLetterhead(): void
  {
    $this->validateOnly('letterhead');
  }

  public function updatedLetterheadSecond(): void
  {
    $this->validateOnly('letterhead_second');
  }

  private function syncTypeFromParent(): void
  {
    $parent = $this->parent_id ? Department::find($this->parent_id) : null;
    if ($parent) {
      $this->type = $parent->type->value;
    }
  }

  /**
   * True bila ini OPD induk (tanpa instansi pengampu).
   */
  public function isRoot(): bool
  {
    return empty($this->parent_id);
  }

  /**
   * Pengguna login sebagai App\Models\User konkret — agar method domain
   * (hasRole, department, dll.) dikenali analisis statis & autocomplete.
   */
  private function currentUser(): User
  {
    /** @var User $user */
    $user = Auth::user();

    return $user;
  }

  protected function rules(): array
  {
    $codeUnique = 'unique:departments,code' . ($this->isEdit ? ',' . $this->department->id : '');

    $rules = [
      'name'      => ['required', 'string', 'max:255', $this->uniqueNameAtSameLevelRule()],
      'type'      => ['required', 'in:' . implode(',', array_column(DepartmentType::cases(), 'value'))],
      // OPD induk (root) tidak punya parent_id — jangan wajibkan, termasuk untuk admin OPD
      // yang mengedit instansinya sendiri. Sub-unit tetap wajib memilih induk.
      'parent_id' => [$this->isSuperAdmin || $this->isRoot() ? 'nullable' : 'required', 'exists:departments,id'],
      'can_view_children_data' => ['boolean'],
      // Kop utama boleh diunggah semua unit (sub-unit yang kosong akan mewarisi induk).
      'letterhead' => ['nullable', 'image', 'max:' . app(AppSettings::class)->uploadMaxKb(true)],
    ];

    // Kode hanya relevan di tingkat induk (OPD).
    if ($this->isRoot()) {
      $rules['code'] = ['nullable', 'string', 'max:30', $codeUnique];
    }

    // Kop kedua (SPT) khusus DPRD.
    if ($this->type === DepartmentType::DPRD->value) {
      $rules['letterhead_second'] = ['nullable', 'image', 'max:' . app(AppSettings::class)->uploadMaxKb(true)];
    }

    return $rules;
  }

  protected function validationAttributes(): array
  {
    return [
      'name'      => 'nama unit kerja',
      'parent_id' => 'instansi induk',
      'type'      => 'tipe entitas',
      'letterhead'        => 'kop surat utama',
      'letterhead_second' => 'kop surat kedua',
    ];
  }

  /**
   * Cegah nama unit kerja duplikat pada tingkat/induk yang sama
   * (parent_id sama), tidak peduli huruf besar/kecil.
   */
  protected function uniqueNameAtSameLevelRule(): \Closure
  {
    return function (string $attribute, $value, \Closure $fail) {
      $parentId = $this->parent_id ? (int) $this->parent_id : null;

      $exists = Department::query()
        ->when($parentId === null, fn ($q) => $q->whereNull('parent_id'))
        ->when($parentId !== null, fn ($q) => $q->where('parent_id', $parentId))
        ->when($this->isEdit, fn ($q) => $q->where('id', '!=', $this->department->id))
        ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($value))])
        ->exists();

      if ($exists) {
        $tingkat = $parentId ? 'di bawah instansi induk yang sama' : 'pada tingkat induk (OPD)';
        $fail("Nama unit kerja \"{$value}\" sudah ada {$tingkat}.");
      }
    };
  }

  public function save()
  {
    try {
      $this->validate();
    } catch (ValidationException $e) {
      $this->toastError('Periksa kembali isian formulir.');
      throw $e;
    }

    // Nama & induk terkunci untuk admin OPD — jaga agar tidak berubah walau field di-bypass.
    if ($this->isParentLocked()) {
      $this->name = $this->department->name;
      $this->parent_id = $this->department->parent_id ?? '';
    }

    // Hanya super admin yang boleh mengubah kebijakan zona data —
    // paksa nilai lama (edit) / bawaan aktif (create) untuk admin OPD.
    if (! $this->isSuperAdmin) {
      $this->can_view_children_data = $this->isEdit
        ? (bool) $this->department->can_view_children_data
        : true;
    }

    $data = [
      'name'      => trim($this->name),
      'type'      => $this->type,
      'parent_id' => $this->parent_id ?: null,
      'can_view_children_data' => $this->can_view_children_data,
    ];

    // Hitung level & warisi atribut dari induk.
    if ($data['parent_id']) {
      $parent = Department::find($data['parent_id']);
      $data['level'] = ($parent->level ?? 1) + 1;
      // Sub-unit BARU ikut tipe induk; saat edit, tipe unit yang sudah ada
      // dipertahankan agar tidak tertimpa (mis. kelurahan tidak berubah jadi kecamatan).
      // Super admin boleh memilih tipe sendiri (mis. kelurahan di bawah kecamatan),
      // jadi pilihannya tidak ditimpa tipe induk.
      if (! $this->isEdit && ! $this->isSuperAdmin) {
        $data['type'] = $parent->type->value;
      }
    } else {
      $data['level'] = 1;
      $data['code']  = $this->code ?: null;
    }

    // Persist dulu agar berkas kop bisa dinamai berdasarkan id (cegah tabrakan
    // nama antar unit yang namanya sama di induk berbeda).
    $dept = $this->isEdit
      ? tap($this->department)->update($data)
      : Department::create($data);

    $this->storeLetterheads($dept);

    if ($this->isEdit) {
      // Bersihkan berkas upload sementara agar preview memakai kop yang baru
      // tersimpan dan indikator "Mengunggah" tidak tertinggal.
      $this->letterhead = null;
      $this->letterhead_second = null;

      $this->toastSuccess("Instansi/OPD {$dept->name} berhasil diperbarui.");

      return;
    }

    return redirect()->route('master.departments.index')
      ->with('success', "Instansi {$dept->name} berhasil ditambahkan.");
  }

  /**
   * Simpan berkas kop surat untuk unit apa pun. Kop utama berlaku untuk semua
   * unit (yang kosong akan mewarisi induk saat render); kop kedua khusus DPRD.
   */
  private function storeLetterheads(Department $dept): void
  {
    $files = [];
    $oldFiles = [];

    if ($this->letterhead) {
      $oldFiles[] = $dept->letterhead;
      $files['letterhead'] = $this->storeLetterhead($this->letterhead, "{$dept->id}_primary", $dept->letterhead);
    }

    if ($this->letterhead_second && $dept->type === DepartmentType::DPRD) {
      $oldFiles[] = $dept->letterhead_second;
      $files['letterhead_second'] = $this->storeLetterhead($this->letterhead_second, "{$dept->id}_secondary", $dept->letterhead_second);
    }

    if ($files) {
      $dept->update($files);

      // Berkas lama baru dihapus setelah path barunya tersimpan, agar kop tidak hilang bila gagal di tengah.
      foreach ($oldFiles as $path) {
        $this->deleteOldFile($path);
      }
    }
  }

  /**
   * Kop surat dicetak ke PDF: format dipertahankan (PNG transparan tetap PNG) dengan resolusi cetak.
   * Di bawah 700 KB disimpan apa adanya agar tulisan kop tidak buram karena dikompres ulang.
   *
   * Nama berkas diberi kode acak 6 digit di setiap unggahan (mis. "36_primary_482915.webp"): server
   * produksi berada di belakang Cloudflare yang meng-cache gambar berjam-jam, jadi nama yang sama akan
   * terus menampilkan kop lama walau berkasnya sudah diganti.
   */
  private function storeLetterhead(UploadedFile $file, string $name, ?string $oldPath): string
  {
    // Kode diacak ulang bila sama dengan kop lama: berkas baru akan menimpanya lalu ikut terhapus.
    do {
      $filename = $name . '_' . sprintf('%06d', random_int(0, 999_999));
    } while ($oldPath && str_starts_with(basename($oldPath), $filename . '.'));

    return app(ImageCompressor::class)->store($file, 'kop-surat', name: $filename, keepFormat: true,
      maxDimension: ImageCompressor::LETTERHEAD_DIMENSION, compressFromKb: ImageCompressor::LETTERHEAD_COMPRESS_FROM_KB);
  }

  private function deleteOldFile(?string $path): void
  {
    if ($path && Str::contains($path, '/')) {
      Storage::disk('public')->delete($path);
    }
  }

  /**
   * Buka modal konfirmasi hapus kop surat untuk target tertentu.
   */
  public function confirmDeleteKop(string $target): void
  {
    $this->deleteKopTarget = in_array($target, ['primary', 'secondary'], true) ? $target : 'primary';
    $this->showDeleteKopModal = true;
  }

  public function closeDeleteKopModal(): void
  {
    $this->showDeleteKopModal = false;
    $this->deleteKopTarget = '';
  }

  /**
   * Hapus berkas kop surat milik instansi ini (bukan yang diwarisi dari induk).
   * Setelah dihapus, unit kembali mewarisi kop induk (bila ada).
   */
  public function deleteKop(): void
  {
    $this->showDeleteKopModal = false;

    if (! $this->isEdit) {
      return;
    }

    $column = $this->deleteKopTarget === 'secondary' ? 'letterhead_second' : 'letterhead';

    $this->deleteOldFile($this->department->{$column});
    $this->department->update([$column => null]);

    $label = $this->deleteKopTarget === 'secondary' ? 'Kop surat kedua (SPT)' : 'Kop surat utama';
    $this->deleteKopTarget = '';

    $this->toastSuccess("{$label} berhasil dihapus.");
  }

  /**
   * Daftar instansi (hierarkis) yang boleh dipilih sebagai induk.
   * Saat edit, instansi ini sendiri & seluruh keturunannya dikecualikan
   * agar tidak terjadi siklus.
   */
  private function getHierarchicalDepartments(): array
  {
    $user = $this->currentUser();

    $excludeIds = collect();
    if ($this->isEdit) {
      $excludeIds = $this->department->getAllRelatedIds();
    }

    // Admin OPD: opsi induk hanya dalam zona datanya (unit di luar zona disembunyikan).
    $allowedIds = null;

    if ($user->hasRole('super_admin')) {
      $roots = Department::whereNull('parent_id')->treeOrder()->get();
    } else {
      $roots = $user->department_id
        ? Department::where('id', $user->department_id)->get()
        : collect();

      $allowedIds = $user->department?->getScopedRelatedIds();
    }

    $list = [];
    foreach ($roots as $root) {
      $this->flattenDepartment($root, 0, $list, $excludeIds, $allowedIds);
    }

    return $list;
  }

  private function flattenDepartment($dept, int $level, array &$list, $excludeIds, $allowedIds = null): void
  {
    if ($excludeIds->contains($dept->id)) {
      return;
    }

    if ($allowedIds !== null && ! $allowedIds->contains($dept->id)) {
      return;
    }

    $dept->display_name = str_repeat('— ', $level) . $dept->name;
    $list[] = $dept;

    foreach ($dept->children()->treeOrder()->get() as $child) {
      $this->flattenDepartment($child, $level + 1, $list, $excludeIds, $allowedIds);
    }
  }

  public function render()
  {
    // Pilihan induk (hierarkis) — jumlah departemen terbatas, aman dimuat penuh.
    $parents = $this->getHierarchicalDepartments();

    // Kop yang sedang diwarisi dari induk (untuk preview di unit yang belum
    // punya kop sendiri). Hanya relevan saat edit.
    $inheritedLetterhead = ($this->isEdit && empty($this->department->letterhead))
      ? $this->department->getInheritedLetterhead()
      : null;

    /** @var \Illuminate\View\View $view */
    $view = view('livewire.departments.form', [
      'parents'      => $parents,
      'types'        => DepartmentType::cases(),
      'isRoot'       => $this->isRoot(),
      'parentLocked' => $this->isParentLocked(),
      'inheritedLetterhead' => $inheritedLetterhead,
    ]);

    // title() = macro Livewire pada Illuminate\View\View (dikenali via _ide_helper.php).
    return $view->title($this->isEdit ? 'Edit Instansi' : 'Tambah Instansi');
  }
}
