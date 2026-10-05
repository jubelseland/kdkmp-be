<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentGatewayReconciliation extends Model
{
    public const STATUS_MATCHED = 'matched';

    public const STATUS_DISCREPANCY = 'discrepancy';

    public const STATUS_FAILED = 'failed';

    /** Lunas di bank, session lokal masih pending (callback & inquiry belum menangkap). */
    public const ISSUE_CALLBACK_MISSING = 'callback_missing';

    /** Lunas di bank, tidak ada session lokal yang bisa dicocokkan. */
    public const ISSUE_UNMATCHED_BANK_PAYMENT = 'unmatched_bank_payment';

    /** Lunas di sistem, tidak ada di laporan bank. */
    public const ISSUE_MISSING_IN_BANK_REPORT = 'missing_in_bank_report';

    protected $fillable = [
        'provider',
        'reconciliation_date',
        'status',
        'bank_count',
        'local_count',
        'matched_count',
        'discrepancy_count',
        'discrepancies',
        'error',
        'reconciled_at',
    ];

    protected function casts(): array
    {
        return [
            'reconciliation_date' => 'date',
            'discrepancies' => 'array',
            'reconciled_at' => 'datetime',
            'bank_count' => 'integer',
            'local_count' => 'integer',
            'matched_count' => 'integer',
            'discrepancy_count' => 'integer',
        ];
    }

    public function hasDiscrepancies(): bool
    {
        return $this->status === self::STATUS_DISCREPANCY;
    }
}
