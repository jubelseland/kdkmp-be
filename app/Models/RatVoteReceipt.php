<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bukti bahwa seorang peserta sudah memberikan suara pada mata acara. Tidak menyimpan pilihan suara.
 */
class RatVoteReceipt extends Model
{
    public $timestamps = false;

    protected $fillable = ['rat_agenda_item_id', 'rat_meeting_attendee_id', 'voted_at'];

    protected function casts(): array
    {
        return ['voted_at' => 'datetime'];
    }

    public function agendaItem(): BelongsTo
    {
        return $this->belongsTo(RatAgendaItem::class, 'rat_agenda_item_id');
    }

    public function attendee(): BelongsTo
    {
        return $this->belongsTo(RatMeetingAttendee::class, 'rat_meeting_attendee_id');
    }
}
