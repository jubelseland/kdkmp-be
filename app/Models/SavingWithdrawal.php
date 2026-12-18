<?php

namespace App\Models;

use App\Helpers\NumberGenerator;
use App\Traits\GuardsFinancialDeletion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SavingWithdrawal extends Model
{
    use GuardsFinancialDeletion, SoftDeletes;

    public const RESIGNATION_REASON = 'Pengunduran diri anggota';

    public const RESIGNATION_SHU_REASON = 'Pembayaran SHU anggota keluar';

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'saving_account_id',
        'amount',
        'reason',
        'member_bank_account_id',
        'status',
        'request_date',
        'approval_date',
        'approved_by',
        'approval_notes',
        'disbursement_date',
        'disbursed_by',
        'disbursement_method',
        'bank_reference_number',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'request_date' => 'date',
        'approval_date' => 'date',
        'disbursement_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Penarikan yang dibuat otomatis untuk anggota yang sudah keluar (saldo simpanan atau SHU); hanya boleh dicairkan.
     */
    public function isFromResignation(): bool
    {
        return in_array($this->reason, [self::RESIGNATION_REASON, self::RESIGNATION_SHU_REASON], true);
    }

    /**
     * Get the cooperative that owns the saving withdrawal.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the member that owns the saving withdrawal.
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the saving account that owns the saving withdrawal.
     */
    public function savingAccount(): BelongsTo
    {
        return $this->belongsTo(SavingAccount::class);
    }

    /**
     * Get the member bank account that owns the saving withdrawal.
     */
    public function memberBankAccount(): BelongsTo
    {
        return $this->belongsTo(MemberBankAccount::class);
    }

    /**
     * Get the user that approved the saving withdrawal.
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the user that disbursed the saving withdrawal.
     */
    public function disbursedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disbursed_by');
    }

    /**
     * Boot method untuk auto-generate bank reference number
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($withdrawal) {
            if (! $withdrawal->bank_reference_number) {
                $withdrawal->bank_reference_number = NumberGenerator::generateWithdrawalBankReference(
                    (int) $withdrawal->cooperative_id,
                );
            }
        });
    }

    public function isDeletionLocked(bool $forceDelete = false): bool
    {
        return $this->getOriginal('status') === 'disbursed' || $this->isFromResignation();
    }
}
