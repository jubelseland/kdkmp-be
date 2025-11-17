<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Partner extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'program_type_id',
        'name',
        'license_number',
        'sk_number',
        'contact_person',
        'phone',
        'email',
        'address',
        'website',
        'description',
        'logo',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the partner.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the program type that owns the partner.
     */
    public function programType(): BelongsTo
    {
        return $this->belongsTo(ProgramType::class);
    }

    /**
     * Get the program packages for the partner.
     */
    public function programPackages(): HasMany
    {
        return $this->hasMany(ProgramPackage::class);
    }
}
