<?php

namespace App\Models;

use App\Helpers\NumberGenerator;
use App\Traits\GuardsFinancialDeletion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MemberResignation extends Model
{
    use GuardsFinancialDeletion, SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'member_id',
        'resignation_number',
        'reason',
        'status',
        'request_date',
        'approval_date',
        'approved_by',
        'approval_notes',
        'resign_date',
    ];

    protected $casts = [
        'request_date' => 'date',
        'approval_date' => 'date',
        'resign_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Boot method untuk auto-generate resignation number
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function (MemberResignation $resignation) {
            if (! $resignation->cooperative_id && $resignation->member_id) {
                $resignation->cooperative_id = Member::query()
                    ->whereKey($resignation->member_id)
                    ->value('cooperative_id');
            }

            if (! $resignation->resignation_number) {
                $resignation->resignation_number = NumberGenerator::generateResignationNumber(
                    $resignation->cooperative_id ? (int) $resignation->cooperative_id : null
                );
            }

            if (! $resignation->request_date) {
                $resignation->request_date = now();
            }
        });
    }

    /**
     * Get the cooperative that owns the resignation.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the member that owns the resignation.
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the user that approved the resignation.
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Pengajuan yang sudah disetujui atau ditolak adalah riwayat keanggotaan, jadi tidak boleh dihapus.
     */
    public function isDeletionLocked(bool $forceDelete = false): bool
    {
        return ! $this->isPending();
    }

    /**
     * Check if resignation is pending.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if resignation is approved.
     */
    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * Check if resignation is rejected.
     */
    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }
}
