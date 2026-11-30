<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Siapa yang bisa dipilih sebagai pelaksana/pengikut SPPD oleh pembuatnya (Tahap 1, Tahap 2, dan
 * validasi server), dan unit mana yang memiliki SPPD-nya.
 *
 *  - Tab "Unit kerja saya" (internal): pegawai dalam lingkup unit kerja pembuat. Super Admin: semua.
 *  - Tab "Luar unit kerja / OPD" (external, permintaan user 2026-11-27): pegawai di luar lingkup itu.
 *    SPPD-nya milik unit kerja pembuat (anggaran, kop, alur), lihat ownerDepartmentFor. Tidak untuk
 *    Super Admin (keputusan user): SPPD buatannya tetap milik unit kerja pelaksana.
 */
class SppdParticipants
{
  /** Pencarian tab Luar unit kerja baru berjalan setelah sekian huruf, agar tidak memuat pegawai seluruh kota. */
  public const EXTERNAL_MIN_SEARCH = 3;

  /** Akun administratif bukan peserta perjalanan. */
  private const ADMIN_ROLES = ['super_admin', 'admin_opd'];

  /** @var array<int, ?Collection> lingkup per akun pembuat selama satu request */
  private array $scopeCache = [];

  /** Unit kerja dalam lingkup pembuat (unitnya + turunan yang berbagi data); null = seluruh sistem (Super Admin). */
  public function scopeIds(User $actor): ?Collection
  {
    if (array_key_exists($actor->id, $this->scopeCache)) {
      return $this->scopeCache[$actor->id];
    }

    return $this->scopeCache[$actor->id] = $actor->hasRole('super_admin')
      ? null
      : ($actor->department?->getScopedRelatedIds() ?? collect([$actor->department_id]));
  }

  /** Pembuat boleh memilih pegawai di luar lingkupnya: bukan Super Admin dan punya unit kerja. */
  public function canPickExternal(User $actor): bool
  {
    return ! $actor->hasRole('super_admin') && $actor->department_id !== null;
  }

  /** Calon pelaksana tab Unit kerja saya: pegawai aktif berunit kerja dalam lingkup pembuat. */
  public function internal(User $actor): Builder
  {
    $ids = $this->scopeIds($actor);

    return $this->base()->when($ids !== null, fn (Builder $q) => $q->whereIn('department_id', $ids));
  }

  /**
   * Calon tab Luar unit kerja / OPD: pegawai aktif di luar lingkup pembuat, bukan anggota DPRD (alur &
   * format SPT-nya khusus Sekretariat DPRD). Pegawai yang sudah punya akun ber-NIP sama di dalam lingkup
   * (pegawai dua OPD) disembunyikan: akun di unit pembuat itulah yang dipakai.
   */
  public function external(User $actor): Builder
  {
    if (! $this->canPickExternal($actor)) {
      return $this->base()->whereRaw('1 = 0');
    }

    return $this->outside($this->scopeIds($actor));
  }

  /**
   * Pegawai di luar unit kerja $unitIds dengan aturan tab Luar unit kerja / OPD (lihat external). Dipakai
   * juga untuk tab pengikut Super Admin, dengan zona data unit pemilik SPPD sebagai "dalam".
   *
   * @param  \Illuminate\Support\Collection<int, int>  $unitIds
   */
  public function outside(Collection $unitIds): Builder
  {
    $ids = $unitIds->all();

    return $this->base()
      ->whereNotIn('department_id', $ids)
      ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', User::DPRD_ROLES))
      ->where(fn (Builder $q) => $q
        ->whereNull('nip')
        ->orWhere('nip', '')
        ->orWhereNotIn('nip', User::query()->select('nip')->whereIn('department_id', $ids)->whereNotNull('nip')->where('nip', '!=', '')));
  }

  /** Cari nama/NIP pada calon peserta. */
  public function search(Builder $query, string $term): Builder
  {
    $term = trim($term);

    return $query->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
      ->where('name', 'like', "%{$term}%")
      ->orWhere('nip', 'like', "%{$term}%")));
  }

  /** Pegawai di luar lingkup pembuat (tab Luar unit kerja / OPD). */
  public function isExternal(User $actor, User $user): bool
  {
    $ids = $this->scopeIds($actor);

    return $ids !== null && ! $ids->contains($user->department_id);
  }

  /**
   * Unit pemilik SPPD bila $actor membuat SPPD untuk pelaksana $pelaksana: unit kerja pelaksana bila
   * dalam lingkup (atau dibuat Super Admin), unit kerja pembuat bila pelaksana dari luar; null bila
   * pegawai itu tidak bisa dipilih.
   */
  public function ownerDepartmentFor(User $actor, User $pelaksana): ?Department
  {
    if ($this->internal($actor)->whereKey($pelaksana->id)->exists()) {
      return $pelaksana->department;
    }

    return $this->external($actor)->whereKey($pelaksana->id)->exists() ? $actor->department : null;
  }

  /** Pegawai aktif berunit kerja, tanpa akun administratif. Tenaga Mitra termasuk. */
  private function base(): Builder
  {
    return User::query()
      ->where('is_active', true)
      ->whereNotNull('department_id')
      ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', self::ADMIN_ROLES));
  }
}
