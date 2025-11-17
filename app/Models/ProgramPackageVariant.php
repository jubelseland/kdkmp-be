<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramPackageVariant extends Model
{
  protected $fillable = [
    'program_package_id',
    'name',
    'price',
  ];

  protected $casts = [
    'price' => 'decimal:2',
    'created_at' => 'datetime',
    'updated_at' => 'datetime',
  ];

  /**
   * Get the program package that owns the variant.
   */
  public function programPackage(): BelongsTo
  {
    return $this->belongsTo(ProgramPackage::class);
  }
}
