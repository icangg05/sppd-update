<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pilihan untuk pegawai saat bertugas dengan anggaran unit kerja lain (SPPD pelaksana luar OPD), per
 * pegawai per unit pemilik: atasan tahap alur yang dipilih (pengganti users.atasan_id) dan PPTK/KPA/
 * Bendahara (pengganti users.pptk_id dst.). Dibaca dan ditulis lewat HostedUser, jadi data pegawai di
 * OPD asalnya tidak tersentuh.
 */
class CrossOpdAssignment extends Model
{
  /** Kolom yang menggantikan kolom users yang sama namanya selama pegawai ditempatkan di unit pemilik. */
  public const FIELDS = ['atasan_id', 'pptk_id', 'kpa_id', 'kpa_label', 'bendahara_id'];

  protected $fillable = ['user_id', 'department_id', ...self::FIELDS];

  public function user(): BelongsTo
  {
    return $this->belongsTo(User::class);
  }

  public function department(): BelongsTo
  {
    return $this->belongsTo(Department::class);
  }
}
