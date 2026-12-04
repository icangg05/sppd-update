<?php

namespace App\Models;

use App\Enums\CostCategory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SppdCostDetail extends Model
{
  protected $fillable = [
    'sppd_request_id',
    'user_id',
    'cost_category',
    'description',
    'airline_name',
    'ticket_number',
    'unit_cost',
    'quantity',
    'total',
    'receipt_photo',
  ];

  protected function casts(): array
  {
    return [
      'cost_category' => CostCategory::class,
      'unit_cost' => 'integer',
      'quantity' => 'integer',
      'total' => 'integer',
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

  /**
   * Auto-calculate total before saving.
   */
  protected static function booted(): void
  {
    static::saving(function (SppdCostDetail $model) {
      $model->total = $model->unit_cost * $model->quantity;
    });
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
