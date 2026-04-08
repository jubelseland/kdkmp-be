<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Loan extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'loan_type_id',
        'loan_number',
        'amount',
        'interest_rate',
        'admin_fee',
        'provision_fee',
        'other_fee',
        'term_months',
        'monthly_installment',
        'total_loan_amount',
        'member_bank_account_id',
        'status',
        'application_date',
        'approval_date',
        'disbursement_date',
        'disbursement_method',
        'collateral_description',
        'collateral_file',
        'purpose',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'interest_rate' => 'decimal:4',
        'admin_fee' => 'decimal:2',
        'provision_fee' => 'decimal:2',
        'other_fee' => 'decimal:2',
        'monthly_installment' => 'decimal:2',
        'total_loan_amount' => 'decimal:2',
        'application_date' => 'date',
        'approval_date' => 'date',
        'disbursement_date' => 'date',
        'collateral_file' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the cooperative that owns the loan.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the member that owns the loan.
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the loan type for the loan.
     */
    public function loanType(): BelongsTo
    {
        return $this->belongsTo(LoanType::class);
    }

    /**
     * Get the loan schedules for the loan.
     */
    public function loanSchedules(): HasMany
    {
        return $this->hasMany(LoanSchedule::class);
    }

    /**
     * Get the loan payments for the loan.
     */
    public function loanPayments(): HasMany
    {
        return $this->hasMany(LoanPayment::class);
    }

    /**
     * Get the member bank account for the loan.
     */
    public function memberBankAccount(): BelongsTo
    {
        return $this->belongsTo(MemberBankAccount::class, 'member_bank_account_id');
    }

    /**
     * Scope a query to only include active loans.
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope a query to only include pending loans.
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope a query to only include approved loans.
     */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Get the interest rate as percentage.
     */
    public function getInterestRatePercentageAttribute(): float
    {
        return $this->interest_rate * 100;
    }

    /**
     * Get the formatted amount.
     */
    public function getAmountFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->amount, 0, ',', '.');
    }

    /**
     * Get the formatted admin fee.
     */
    public function getAdminFeeFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->admin_fee, 0, ',', '.');
    }

    /**
     * Get the formatted total loan amount.
     */
    public function getTotalLoanAmountFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->total_loan_amount, 0, ',', '.');
    }

    /**
     * Get the formatted monthly installment.
     */
    public function getMonthlyInstallmentFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->monthly_installment, 0, ',', '.');
    }

    /**
     * Get the outstanding balance (calculated).
     */
    public function getOutstandingBalanceAttribute(): float
    {
        $totalPaid = $this->loanPayments()
            ->where('status', 'confirmed')
            ->sum('amount');

        return $this->total_loan_amount - $totalPaid;
    }

    /**
     * Get the formatted outstanding balance.
     */
    public function getOutstandingBalanceFormattedAttribute(): string
    {
        return 'Rp '.number_format($this->outstanding_balance, 0, ',', '.');
    }

    /**
     * Set the collateral file attribute.
     */
    public function setCollateralFileAttribute($value)
    {
        if (is_array($value)) {
            $this->attributes['collateral_file'] = json_encode($value);
        } else {
            $this->attributes['collateral_file'] = $value;
        }
    }

    /**
     * Get the collateral file attribute.
     */
    public function getCollateralFileAttribute($value)
    {
        if (is_string($value)) {
            return json_decode($value, true) ?? [];
        }

        return $value ?? [];
    }

    /**
     * Generate loan schedules automatically.
     */
    public function generateSchedules(): void
    {
        // Hapus schedule lama jika ada (soft delete)
        $this->loanSchedules()->delete();

        $principalAmount = $this->amount;
        $interestRate = $this->interest_rate;
        $termMonths = $this->term_months;
        $monthlyInstallment = $this->monthly_installment;
        $disbursementDate = $this->disbursement_date ?? now();

        // Hitung pokok per bulan (sama rata) - bulatkan ke atas
        $principalPerMonth = ceil($principalAmount / $termMonths);

        // Hitung bunga flat per bulan (sama setiap bulan)
        $interestPerMonth = ($principalAmount * $interestRate) / 100;

        // Hitung sisa pokok yang belum dibagi
        $remainingPrincipal = $principalAmount - ($principalPerMonth * $termMonths);

        for ($i = 1; $i <= $termMonths; $i++) {
            // Hitung tanggal jatuh tempo (setiap bulan dari tanggal pencairan)
            $dueDate = $disbursementDate->copy()->addMonths($i);

            // Hitung pokok untuk angsuran ini
            $currentPrincipal = $principalPerMonth;

            // Kurangi sisa pokok dari angsuran terakhir
            if ($i === $termMonths) {
                $currentPrincipal += $remainingPrincipal;
            }

            // Total angsuran = pokok + bunga (flat)
            $totalAmount = $currentPrincipal + $interestPerMonth;

            // Buat schedule
            $this->loanSchedules()->create([
                'cooperative_id' => $this->cooperative_id,
                'installment_number' => $i,
                'due_date' => $dueDate,
                'principal_amount' => $currentPrincipal,
                'interest_amount' => $interestPerMonth,
                'total_amount' => $totalAmount,
                'paid_amount' => 0,
                'remaining_amount' => $totalAmount,
                'status' => 'pending',
                'penalty_fee' => 0,
                'penalty_paid' => 0,
                'penalty_remaining' => 0,
            ]);
        }
    }

    /**
     * Check if schedules are generated for this loan.
     */
    public function hasSchedules(): bool
    {
        return $this->loanSchedules()->count() > 0;
    }

    /**
     * Get the next due schedule.
     */
    public function getNextDueSchedule()
    {
        return $this->loanSchedules()
            ->where('status', 'pending')
            ->orderBy('due_date')
            ->first();
    }

    /**
     * Get overdue schedules.
     */
    public function getOverdueSchedules()
    {
        return $this->loanSchedules()
            ->where('status', 'pending')
            ->whereDate('due_date', '<', now()->toDateString())
            ->orderBy('due_date');
    }
}
