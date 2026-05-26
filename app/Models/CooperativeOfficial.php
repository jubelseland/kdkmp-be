<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CooperativeOfficial extends Model
{
    protected $fillable = [
        'cooperative_id',
        'nik',
        'name',
        'npwp',
        'phone',
        'board_role',
        'position',
        'gender',
        'synced_from_simkopdes_at',
    ];

    protected function casts(): array
    {
        return [
            'synced_from_simkopdes_at' => 'datetime',
        ];
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }
}
