<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Vinkla\Hashids\Facades\Hashids;

class Rank extends Model
{
  protected $fillable = ['name', 'group'];

  /** Golongan/ruang PNS (I/a s.d. IV/e) lalu golongan PPPK (I s.d. XVII), terendah → tertinggi. */
  public const GROUPS = [
    'I/a', 'I/b', 'I/c', 'I/d',
    'II/a', 'II/b', 'II/c', 'II/d',
    'III/a', 'III/b', 'III/c', 'III/d',
    'IV/a', 'IV/b', 'IV/c', 'IV/d', 'IV/e',
    'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX',
    'X', 'XI', 'XII', 'XIII', 'XIV', 'XV', 'XVI', 'XVII',
  ];

  public function users(): HasMany
  {
    return $this->hasMany(User::class);
  }

  /**
   * Urutkan dari golongan terendah mengikuti GROUPS (bukan abjad, yang menaruh IX sebelum VI);
   * tanpa golongan di akhir, lalu nama. CASE dipakai agar berjalan di MySQL maupun SQLite
   * (FIELD() hanya ada di MySQL).
   */
  public function scopeOrderByGroup(Builder $query): Builder
  {
    $column = $query->getQuery()->getGrammar()->wrap('group');

    return $query
      ->orderByRaw(
        "CASE {$column} " . str_repeat('WHEN ? THEN ? ', count(self::GROUPS)) . 'ELSE ? END',
        [...collect(self::GROUPS)->flatMap(fn ($group, $i) => [$group, $i])->all(), count(self::GROUPS)],
      )
      ->orderBy('name');
  }

  /**
   * Bobot golongan untuk pengurutan (semakin besar semakin tinggi). PNS
   * "III/b" = 32; PPPK I–XVII disetarakan dengan golongan PNS (mis. IX ≈ III/a).
   */
  public function weight(): int
  {
    $roman = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6, 'VII' => 7, 'VIII' => 8, 'IX' => 9,
      'X' => 10, 'XI' => 11, 'XII' => 12, 'XIII' => 13, 'XIV' => 14, 'XV' => 15, 'XVI' => 16, 'XVII' => 17];
    $group = strtoupper(trim((string) $this->group));

    // PNS: golongan/ruang, mis. "IV/a".
    if (preg_match('/^(I{1,3}|IV)\/([A-E])$/', $group, $m)) {
      return $roman[$m[1]] * 10 + (ord($m[2]) - 64);
    }

    // PPPK: I–IV ≈ gol. I, V–VIII ≈ II, IX–XII ≈ III, XIII–XVII ≈ IV.
    $n = $roman[$group] ?? 0;

    return match (true) {
      $n >= 13 => 40 + ($n - 12),
      $n >= 9  => 30 + ($n - 8),
      $n >= 5  => 20 + ($n - 4),
      $n >= 1  => 10 + $n,
      default  => 0,
    };
  }

  /**
   * Teks Pangkat/Golongan pada dokumen SPT, mis. "Penata, Gol. III/c". Bagian yang
   * kosong tidak dicetak; bila keduanya kosong hasilnya null dan barisnya tidak dicetak.
   */
  public static function pangkatGolongan(?string $name, ?string $group): ?string
  {
    $parts = array_filter([trim((string) $name), filled($group) ? 'Gol. ' . trim($group) : '']);

    return $parts === [] ? null : implode(', ', $parts);
  }

  /**
   * ID pangkat dalam bentuk hashids — dipakai pada query string (mis. filter
   * pegawai) agar ID asli tidak terekspos di URL.
   */
  public function hashid(): string
  {
    return Hashids::encode($this->getKey());
  }

  /**
   * Decode hashids menjadi ID asli. Mengembalikan null bila tidak valid.
   */
  public static function decodeHashid(?string $hash): ?int
  {
    $decoded = $hash ? Hashids::decode($hash) : [];

    return $decoded[0] ?? null;
  }
}
