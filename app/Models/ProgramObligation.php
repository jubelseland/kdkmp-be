<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgramObligation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'program_account_id',
        'installment_number',
        'period_year',
        'period_month',
        'obligated_amount',
        'paid_amount',
        'remaining_amount',
        'due_date',
        'status',
        'paid_off_date',
    ];

    protected $casts = [
        'installment_number' => 'integer',
        'period_year' => 'integer',
        'period_month' => 'integer',
        'obligated_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'due_date' => 'date',
        'paid_off_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the program obligation.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the program account that owns the program obligation.
     */
    public function programAccount(): BelongsTo
    {
        return $this->belongsTo(ProgramAccount::class);
    }

    /**
     * Get the program transactions for the program obligation.
     */
    public function programTransactions(): HasMany
    {
        return $this->hasMany(ProgramTransaction::class);
    }

    /**
     * Boot method untuk auto-update amounts
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($obligation) {
            // Set remaining_amount saat pertama kali dibuat
            if (!isset($obligation->remaining_amount)) {
                $obligation->remaining_amount = $obligation->obligated_amount;
            }
            if (!isset($obligation->paid_amount)) {
                $obligation->paid_amount = 0;
            }
        });

        static::updating(function ($obligation) {
            // Update remaining_amount saat paid_amount berubah
            if ($obligation->isDirty('paid_amount')) {
                $obligation->remaining_amount = max(0, $obligation->obligated_amount - $obligation->paid_amount);

                // Update status jika sudah lunas
                if ($obligation->remaining_amount <= 0) {
                    $obligation->status = 'paid';
                    if (!$obligation->paid_off_date) {
                        $obligation->paid_off_date = now();
                    }
                } else {
                    // Cek apakah sudah lewat due_date
                    if ($obligation->due_date && $obligation->due_date < now() && $obligation->status !== 'paid') {
                        $obligation->status = 'overdue';
                    }
                }
            }
        });
    }

    /**
     * Update paid amount dari transaksi yang terkait
     */
    public function updatePaidAmount()
    {
        $totalPaid = $this->programTransactions()
            ->where('confirmation_status', 'confirmed')
            ->where('transaction_type', 'deposit')
            ->sum('amount');

        $this->update([
            'paid_amount' => $totalPaid,
        ]);
    }

    /**
     * Check if obligation is overdue
     */
    public function isOverdue(): bool
    {
        return $this->status === 'overdue' ||
            ($this->due_date && $this->due_date < now() && $this->status !== 'paid');
    }

    /**
     * Get period label (e.g., "Februari 2025")
     */
    public function getPeriodLabelAttribute(): string
    {
        $monthNames = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember'
        ];

        $monthName = $monthNames[$this->period_month] ?? "Bulan {$this->period_month}";
        return "{$monthName} {$this->period_year}";
    }
}
