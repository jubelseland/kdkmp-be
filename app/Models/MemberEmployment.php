<?php

namespace App\Models;

use App\Enums\EmploymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Data kepegawaian satu anggota koperasi pegawai. Disimpan lewat MemberEmploymentService. */
class MemberEmployment extends Model
{
    protected $fillable = [
        'member_id',
        'agency_id',
        'status',
        'nip',
        'grade',
    ];

    protected function casts(): array
    {
        return [
            'status' => EmploymentStatus::class,
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withTrashed();
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
