<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberBankAccount extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'bank_name',
        'account_number',
        'account_holder_name',
        'is_active',
        'is_primary',
        'description',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_primary' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Boot method untuk auto-populate cooperative_id
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($bankAccount) {
            // Auto-fill cooperative_id from member if not provided
            if (empty($bankAccount->cooperative_id) && $bankAccount->member_id) {
                $member = Member::find($bankAccount->member_id);
                if ($member) {
                    $bankAccount->cooperative_id = $member->cooperative_id;
                }
            }
        });
    }

    /**
     * Get the cooperative that owns the bank account.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the member that owns the bank account.
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
