<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class SimkopdesOutbox extends Model
{
    protected $guarded = [];

    protected $casts = [
        'payload_json' => 'array',
        'last_response_json' => 'array',
        'next_attempt_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if (! $model->correlation_id) {
                $model->correlation_id = (string) Str::uuid();
            }
        });
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function related(): MorphTo
    {
        return $this->morphTo();
    }
}
