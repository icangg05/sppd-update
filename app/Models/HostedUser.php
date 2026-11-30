<?php

namespace App\Models;

use App\Enums\DepartmentType;
use Illuminate\Support\Arr;
use LogicException;
use Spatie\Permission\Models\Role;

/**
 * Pelaksana dari luar unit kerja/OPD yang "ditempatkan" di unit pemilik SPPD (permintaan user
 * 2026-11-27): alur persetujuan, calon pejabat, dan pejabat keuangan dihitung seolah-olah pegawai itu
 * berada di unit pemilik, tanpa mengubah datanya di OPD asal.
 *
 *  - department / department_id = unit pemilik; role dipetakan ke tingkat yang sama di tipe unit itu
 *    (mis. Camat di Bagian Setda → Kepala OPD), sehingga alur unit pemilik yang berlaku.
 *  - atasan_id, pptk_id, kpa_id, kpa_label, bendahara_id dibaca dari CrossOpdAssignment (per pegawai per
 *    unit pemilik). update() pada kolom itu ditulis ke sana, bukan ke tabel users.
 *  - Tidak pernah disimpan: save()/delete()/refresh() melempar exception agar unit kerja asli pegawai
 *    tidak tertimpa unit pemilik.
 */
class HostedUser extends User
{
  protected $table = 'users';

  private ?CrossOpdAssignment $assignment = null;

  private ?User $account = null;

  /**
   * Pelaksana sebagaimana dipakai SPPD milik $owner: ditempatkan bila unit pemilik bukan unit kerjanya,
   * selain itu pegawai itu sendiri.
   */
  public static function forOwner(User $user, ?Department $owner): User
  {
    if (! $owner || $owner->id === $user->department_id) {
      return $user;
    }

    return self::place($user, $owner);
  }

  public static function place(User $user, Department $owner): self
  {
    $placed = new self;
    $placed->setRawAttributes($user->getAttributes(), true);
    $placed->exists = true;
    $placed->account = $user;

    $placed->assignment = CrossOpdAssignment::firstOrNew(['user_id' => $user->id, 'department_id' => $owner->id]);
    $choices = array_fill_keys(CrossOpdAssignment::FIELDS, null);
    foreach (CrossOpdAssignment::FIELDS as $field) {
      $choices[$field] = $placed->assignment->getAttribute($field);
    }
    $placed->setRawAttributes(array_merge($placed->getAttributes(), $choices, ['department_id' => $owner->id]), true);

    $placed->setRelation('department', $owner);
    $placed->setRelation('roles', self::rolesIn($user, $owner));
    if ($user->relationLoaded('position')) {
      $placed->setRelation('position', $user->position);
    }

    return $placed;
  }

  /** Role pegawai di tingkat yang sama pada tipe unit pemilik: Camat/Lurah/Kapus ↔ Kepala OPD, dst. */
  private static function rolesIn(User $user, Department $owner): \Illuminate\Database\Eloquent\Collection
  {
    $user->loadMissing('roles');

    return $user->roles->map(function (Role $role) use ($owner) {
      $name = DepartmentType::genericRole($role->name);
      $name = $owner->type ? $owner->type->specificRole($name) : $name;
      if ($name === $role->name) {
        return $role;
      }

      return Role::where('name', $name)->where('guard_name', $role->guard_name)->first() ?? $role;
    });
  }

  /** Akun pegawai yang sebenarnya (unit kerja di OPD asalnya). */
  public function originalAccount(): User
  {
    return $this->account;
  }

  /** Relasi peran & kepemilikan tetap memakai kelas User (model_type, kunci asing user_id). */
  public function getMorphClass()
  {
    return (new User)->getMorphClass();
  }

  public function getForeignKey()
  {
    return 'user_id';
  }

  /**
   * Hanya pilihan selama ditempatkan (atasan tahap alur, PPTK/KPA/Bendahara) yang boleh diubah, dan
   * disimpan di CrossOpdAssignment. Kolom lain ditolak.
   */
  public function update(array $attributes = [], array $options = [])
  {
    $others = array_diff(array_keys($attributes), CrossOpdAssignment::FIELDS);
    if ($others !== []) {
      throw new LogicException('Pegawai luar unit hanya dapat diubah pilihan alur & pejabat keuangannya, bukan ' . implode(', ', $others) . '.');
    }

    $this->assignment->fill($attributes)->save();
    $this->setRawAttributes(array_merge($this->getAttributes(), Arr::only($this->assignment->getAttributes(), array_keys($attributes))), true);
    foreach (['atasan_id' => 'atasan', 'pptk_id' => 'pptkChoice', 'kpa_id' => 'kpaChoice', 'bendahara_id' => 'bendaharaChoice'] as $field => $relation) {
      if (array_key_exists($field, $attributes)) {
        $this->unsetRelation($relation);
      }
    }

    return true;
  }

  public function save(array $options = [])
  {
    throw new LogicException('Pegawai luar unit (HostedUser) tidak boleh disimpan: unit kerja aslinya akan tertimpa.');
  }

  public function delete()
  {
    throw new LogicException('Pegawai luar unit (HostedUser) tidak boleh dihapus.');
  }

  public function refresh()
  {
    throw new LogicException('Muat ulang akun asli pegawai, bukan HostedUser.');
  }

  public function fresh($with = [])
  {
    throw new LogicException('Muat ulang akun asli pegawai, bukan HostedUser.');
  }
}
