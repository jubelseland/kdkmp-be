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

    /**
     * Nama koperasi terkait antrian (related bisa Cooperative atau SavingTransaction).
     *
     * Relasi `related` (dan `cooperative` untuk SavingTransaction) harus di-eager load
     * oleh pemanggil — jangan lazy load karena Model::preventLazyLoading aktif di non-production.
     */
    public function cooperativeLabel(): ?string
    {
        if (! $this->relationLoaded('related')) {
            return null;
        }

        $related = $this->getRelation('related');

        if ($related instanceof Cooperative) {
            return $related->name;
        }

        if ($related instanceof SavingTransaction) {
            if (! $related->relationLoaded('cooperative')) {
                return null;
            }

            return $related->getRelation('cooperative')?->name;
        }

        return null;
    }
}
