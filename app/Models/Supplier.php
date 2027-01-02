<?php

namespace App\Models;

use App\Enums\SupplierType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Penitip barang konsinyasi: perorangan atau badan usaha, anggota koperasi atau bukan. */
class Supplier extends Model
{
    protected $fillable = [
        'cooperative_id',
        'type',
        'identity_number',
        'name',
        'phone',
        'email',
        'member_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'type' => SupplierType::class,
            'is_active' => 'boolean',
        ];
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /** Data anggotanya, bila supplier ini juga anggota. Tautannya tetap ada walau ia sudah keluar. */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withTrashed();
    }

    public function consignedProducts(): HasMany
    {
        return $this->hasMany(Product::class)->consigned();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_active'), true);
    }

    /** Hanya supplier yang sekarang anggota aktif, atau sebaliknya. */
    public function scopeMembership(Builder $query, bool $isMember): Builder
    {
        $activeMembers = Member::query()->where('membership_status', 'active')->select('id');

        return $isMember
            ? $query->whereIn($query->qualifyColumn('member_id'), $activeMembers)
            : $query->where(fn (Builder $query) => $query->whereNull('member_id')->orWhereNotIn('member_id', $activeMembers));
    }

    /** Anggota yang sudah keluar atau dihapus tidak dihitung anggota lagi. */
    public function isMember(): bool
    {
        return $this->member !== null && $this->member->membership_status === 'active' && ! $this->member->trashed();
    }

    /** Tanda keanggotaan untuk daftar dan pilihan penitip. */
    public function membershipLabel(): string
    {
        return $this->isMember() ? 'Anggota' : 'Bukan anggota';
    }

    /** Keterangan singkat di bawah nama penitip: Badan usaha, Anggota, atau Bukan anggota. */
    public function kindLabel(): string
    {
        return $this->type === SupplierType::Business ? $this->type->label() : $this->membershipLabel();
    }
}
