<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SppdActualExpense extends Model
{
  protected $fillable = [
    'sppd_request_id',
    'user_id',
    'description',
    'amount',
    'receipt_file',
  ];

  protected function casts(): array
  {
    return [
      'amount' => 'integer',
    ];
  }

  /**
   * Uraian selalu diawali huruf kapital (ucfirst), baik saat disimpan maupun dibaca, jadi data lama
   * yang terlanjur huruf kecil ikut tampil rapi di tabel dan PDF tanpa migrasi data.
   */
  protected function description(): Attribute
  {
    return Attribute::make(
      get: fn (?string $value) => $value === null ? null : Str::ucfirst($value),
      set: fn (?string $value) => $value === null ? null : Str::ucfirst(trim($value)),
    );
  }

  public function sppdRequest(): BelongsTo
  {
    return $this->belongsTo(SppdRequest::class);
  }

  public function user(): BelongsTo
  {
    return $this->belongsTo(User::class);
  }
}
