<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgramPackage extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'program_type_id',
        'partner_id',
        'name',
        'description',
        'price',
        'images',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'images' => 'array',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the program package.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the program type that owns the program package.
     */
    public function programType(): BelongsTo
    {
        return $this->belongsTo(ProgramType::class);
    }

    /**
     * Get the partner that owns the program package.
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * Get the variants for the program package.
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProgramPackageVariant::class);
    }

    /**
     * Get the program accounts for the program package.
     */
    public function programAccounts(): HasMany
    {
        return $this->hasMany(ProgramAccount::class);
    }
}
