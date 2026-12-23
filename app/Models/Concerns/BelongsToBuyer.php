<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Data belanja milik akun pembeli, baik anggota maupun pelanggan umum.
 */
trait BelongsToBuyer
{
    public static function bootBelongsToBuyer(): void
    {
        // Data yang dibuat atas nama anggota (misalnya dari panel) ikut tercatat ke akunnya.
        static::creating(function (Model $model): void {
            if (! $model->user_id && $model->member_id) {
                $model->user_id = $model->member()->value('user_id');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Milik akun ini, termasuk data lama yang hanya tercatat pada data anggotanya.
     */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        $memberId = $user->member?->id;

        return $query->where(function (Builder $owned) use ($user, $memberId): void {
            $owned->where($owned->qualifyColumn('user_id'), $user->id);

            if ($memberId) {
                $owned->orWhere($owned->qualifyColumn('member_id'), $memberId);
            }
        });
    }
}
