<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShuAllocationSetting extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'is_active',
        'description',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns this setting.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the allocation items for this setting.
     */
    public function items(): HasMany
    {
        return $this->hasMany(ShuAllocationItem::class)->orderBy('order');
    }

    /**
     * Get total percentage of all items.
     */
    public function getTotalPercentageAttribute(): float
    {
        return $this->items()->sum('percentage');
    }

    /**
     * Scope a query to only include active settings.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Auto-create allocation items dari master data saat setting dibuat.
     */
    public static function createDefaultItems(int $cooperativeId): ShuAllocationSetting
    {
        $setting = self::create([
            'cooperative_id' => $cooperativeId,
            'is_active' => true,
            'description' => 'Pengaturan alokasi SHU default dengan 9 kategori fixed',
        ]);

        // Global + tipe milik koperasi ini (bukan tipe koperasi lain)
        $allocationTypes = \App\Models\ShuAllocationType::query()
            ->forCooperative($cooperativeId)
            ->orderBy('order')
            ->get();

        foreach ($allocationTypes as $type) {
            $setting->items()->create([
                'shu_allocation_type_id' => $type->id,
                'is_active' => true, // Default aktif, bisa dinonaktifkan per koperasi untuk kategori opsional
                'percentage' => 0, // Default 0%, admin harus set manual
                'order' => $type->order,
                'description' => null,
            ]);
        }

        return $setting;
    }
}
