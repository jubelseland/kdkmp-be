<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jejak perubahan limit belanja kredit anggota: siapa, kapan, dari berapa ke berapa, dan alasannya. */
class MemberCreditLimitChange extends Model
{
    protected $fillable = [
        'cooperative_id',
        'member_id',
        'old_limit',
        'new_limit',
        'reason',
        'changed_by',
    ];

    protected function casts(): array
    {
        return [
            'old_limit' => 'decimal:2',
            'new_limit' => 'decimal:2',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
