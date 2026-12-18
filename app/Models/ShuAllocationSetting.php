<?php

namespace App\Models;

use App\Enums\ShuCapitalBalanceMethod;
use App\Enums\ShuResignedMemberPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShuAllocationSetting extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'is_active',
        'description',
        'capital_balance_method',
        'resigned_member_policy',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'capital_balance_method' => ShuCapitalBalanceMethod::class,
        'resigned_member_policy' => ShuResignedMemberPolicy::class,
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
     * Sisa persentase yang masih boleh dialokasikan agar total tidak melebihi 100%,
     * relatif terhadap item lain pada pengaturan ini.
     */
    public function remainingPercentageCapacity(?int $excludeShuAllocationItemId = null): float
    {
        $used = $excludeShuAllocationItemId !== null
            ? (float) $this->items()->whereKeyNot($excludeShuAllocationItemId)->sum('percentage')
            : (float) $this->items()->sum('percentage');

        return round(max(0.0, 100.0 - $used), 2);
    }

    /**
     * Apakah tipe alokasi master sudah dipakai pada item pengaturan ini
     * (satu tipe hanya boleh muncul sekali per pengaturan).
     */
    public function allocationTypeAlreadyUsed(int $allocationTypeId, ?int $excludeShuAllocationItemId = null): bool
    {
        $query = $this->items()->where('shu_allocation_type_id', $allocationTypeId);

        if ($excludeShuAllocationItemId !== null) {
            $query->whereKeyNot($excludeShuAllocationItemId);
        }

        return $query->exists();
    }

    /**
     * Apakah tipe master boleh dipakai pada pengaturan ini:
     * tipe global (semua koperasi) atau tipe yang cooperative_id-nya sama dengan pengaturan.
     */
    public function allocationTypeIsAssignableToCooperative(int $allocationTypeId): bool
    {
        return ShuAllocationType::query()
            ->forCooperative((int) $this->cooperative_id)
            ->whereKey($allocationTypeId)
            ->exists();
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
        $allocationTypes = ShuAllocationType::query()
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
