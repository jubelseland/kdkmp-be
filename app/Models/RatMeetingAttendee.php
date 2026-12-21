<?php

namespace App\Models;

use App\Enums\RatMeetingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Anggota yang berhak hadir pada rapat anggota, beserta catatan kehadirannya pada sesi yang berjalan.
 * Nomor dan nama anggota disalin saat undangan disusun agar daftar hadir tetap utuh.
 */
class RatMeetingAttendee extends Model
{
    public const STATUS_INVITED = 'invited';

    public const STATUS_PRESENT = 'present';

    public const RSVP_ATTENDING = 'attending';

    public const RSVP_NOT_ATTENDING = 'not_attending';

    protected $fillable = [
        'rat_meeting_id',
        'member_id',
        'member_number',
        'member_name',
        'status',
        'rsvp',
        'rsvp_at',
        'attendance_mode',
        'checked_in_at',
        'checked_in_by',
    ];

    protected function casts(): array
    {
        return [
            'attendance_mode' => RatMeetingMode::class,
            'checked_in_at' => 'datetime',
            'rsvp_at' => 'datetime',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(RatMeeting::class, 'rat_meeting_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function checkedInByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    public function isPresent(): bool
    {
        return $this->status === self::STATUS_PRESENT;
    }
}
