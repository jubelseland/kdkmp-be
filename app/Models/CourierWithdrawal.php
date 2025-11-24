<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourierWithdrawal extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'courier_id',
        'courier_bank_id',
        'withdrawal_number',
        'amount',
        'notes',
        'status',
        'request_date',
        'approval_date',
        'approved_by',
        'approval_notes',
        'disbursement_date',
        'disbursed_by',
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
     * Get the cooperative that owns the withdrawal.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the courier that owns the withdrawal.
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    /**
     * Get the bank account used for this withdrawal.
     */
    public function courierBank(): BelongsTo
    {
        return $this->belongsTo(CourierBankAccount::class, 'courier_bank_id');
    }

    /**
     * Get the user that approved the withdrawal.
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the user that disbursed the withdrawal.
     */
    public function disbursedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disbursed_by');
    }

    /**
     * Boot method untuk auto-generate withdrawal number
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($withdrawal) {
            if (empty($withdrawal->withdrawal_number)) {
                $withdrawal->withdrawal_number = $withdrawal->generateWithdrawalNumber();
            }

            // Auto-set cooperative_id from courier if not set
            if (empty($withdrawal->cooperative_id) && $withdrawal->courier_id) {
                $courier = Courier::find($withdrawal->courier_id);
                if ($courier && $courier->cooperative_id) {
                    $withdrawal->cooperative_id = $courier->cooperative_id;
                }
            }
        });
    }

    /**
     * Generate unique withdrawal number dengan retry untuk handle race condition
     */
    public function generateWithdrawalNumber(): string
    {
        $date = now()->format('Ymd');
        $maxRetries = 10;
        $retry = 0;

        do {
            // Cari semua withdrawal hari ini dengan nomor yang valid
            $todayWithdrawals = static::whereDate('created_at', now())
                ->whereNotNull('withdrawal_number')
                ->where('withdrawal_number', '!=', 'Akan di-generate otomatis')
                ->where('withdrawal_number', 'like', 'CWD-' . $date . '-%')
                ->pluck('withdrawal_number')
                ->filter(function ($number) {
                    return preg_match('/CWD-\d{8}-(\d{4})$/', $number);
                })
                ->map(function ($number) {
                    preg_match('/-(\d{4})$/', $number, $matches);
                    return (int) ($matches[1] ?? 0);
                })
                ->sort()
                ->values();

            // Generate sequence number
            if ($todayWithdrawals->isNotEmpty()) {
                $sequence = $todayWithdrawals->last() + 1;
            } else {
                $sequence = 1;
            }

            $withdrawalNumber = 'CWD-' . $date . '-' . str_pad($sequence, 4, '0', STR_PAD_LEFT);

            // Cek apakah nomor sudah ada (untuk handle race condition)
            $exists = static::where('withdrawal_number', $withdrawalNumber)->exists();

            if (!$exists) {
                return $withdrawalNumber;
            }

            $retry++;
            // Jika masih duplicate, increment sequence dan coba lagi
            $sequence++;
        } while ($retry < $maxRetries);

        // Fallback: tambahkan microtime untuk memastikan unique
        $microtime = substr(str_replace('.', '', microtime(true)), -6);
        return 'CWD-' . $date . '-' . str_pad($sequence, 4, '0', STR_PAD_LEFT) . '-' . $microtime;
    }
}
