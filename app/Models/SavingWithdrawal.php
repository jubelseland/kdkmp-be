<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavingWithdrawal extends Model
{
    use SoftDeletes;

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
            if (!$withdrawal->bank_reference_number) {
                $withdrawal->bank_reference_number = $withdrawal->generateBankReferenceNumber();
            }
        });
    }

    /**
     * Generate unique bank reference number
     * Format: BANK_NAME + DATE + 4_DIGIT_ALPHABET
     * Example: BCA10102025DFAC
     */
    public function generateBankReferenceNumber()
    {
        // Get bank name from member bank account
        $bankName = $this->memberBankAccount?->bank_name ?? 'UNKNOWN';

        // Clean bank name (remove spaces, special chars, convert to uppercase)
        $bankCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $bankName));

        // Limit to 3 characters for bank code
        $bankCode = substr($bankCode, 0, 3);

        // Generate date in DDMMYYYY format
        $date = now()->format('dmY');

        // Generate 4 random alphabetic characters
        $randomChars = '';
        for ($i = 0; $i < 4; $i++) {
            $randomChars .= chr(rand(65, 90)); // A-Z
        }

        $referenceNumber = $bankCode . $date . $randomChars;

        // Ensure uniqueness
        while (static::where('bank_reference_number', $referenceNumber)->exists()) {
            $randomChars = '';
            for ($i = 0; $i < 4; $i++) {
                $randomChars .= chr(rand(65, 90)); // A-Z
            }
            $referenceNumber = $bankCode . $date . $randomChars;
        }

        return $referenceNumber;
    }
}
