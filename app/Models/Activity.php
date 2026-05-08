<?php

namespace App\Models;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

class Activity extends SpatieActivity
{
    protected static function booted(): void
    {
        static::creating(function (self $activity): void {
            if ($activity->cooperative_id !== null) {
                return;
            }

            $tenant = Filament::getTenant();
            if ($tenant instanceof Cooperative) {
                $activity->cooperative_id = $tenant->getKey();

                return;
            }

            $user = Auth::user();
            if ($user instanceof User && $user->cooperative_id !== null) {
                $activity->cooperative_id = $user->cooperative_id;

                return;
            }

            if ($activity->causer_type === User::class && filled($activity->causer_id)) {
                $activity->cooperative_id = User::query()
                    ->whereKey($activity->causer_id)
                    ->value('cooperative_id');
            }
        });
    }

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }
}
