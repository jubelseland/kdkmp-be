<?php

namespace App\Listeners;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use STS\FilamentImpersonate\Events\EnterImpersonation;
use STS\FilamentImpersonate\Events\LeaveImpersonation;

class LogImpersonationActivity
{
    public function handleEnter(EnterImpersonation $event): void
    {
        $this->write(
            event: 'entered',
            description: sprintf(
                'Impersonation started: %s → %s',
                $this->displayName($event->impersonator),
                $this->displayName($event->impersonated),
            ),
            impersonator: $event->impersonator,
            impersonated: $event->impersonated,
        );
    }

    public function handleLeave(LeaveImpersonation $event): void
    {
        $this->write(
            event: 'left',
            description: sprintf(
                'Impersonation ended: %s left %s',
                $this->displayName($event->impersonator),
                $this->displayName($event->impersonated),
            ),
            impersonator: $event->impersonator,
            impersonated: $event->impersonated,
        );
    }

    private function write(
        string $event,
        string $description,
        Authenticatable $impersonator,
        ?Authenticatable $impersonated,
    ): void {
        try {
            Activity::query()->create([
                'log_name' => 'impersonation',
                'description' => $description,
                'subject_type' => $impersonated instanceof Model ? $impersonated->getMorphClass() : null,
                'subject_id' => $impersonated instanceof Model ? $impersonated->getKey() : null,
                'causer_type' => $impersonator instanceof Model ? $impersonator->getMorphClass() : null,
                'causer_id' => $impersonator->getAuthIdentifier(),
                'event' => $event,
                'properties' => [
                    'impersonator_id' => $impersonator->getAuthIdentifier(),
                    'impersonator_email' => $impersonator->email ?? null,
                    'impersonated_id' => $impersonated?->getAuthIdentifier(),
                    'impersonated_email' => $impersonated?->email ?? null,
                ],
                'cooperative_id' => $impersonated instanceof User
                    ? $impersonated->cooperative_id
                    : null,
            ]);
        } catch (\Throwable) {
            // Jangan ganggu alur impersonation jika audit gagal.
        }
    }

    private function displayName(?Authenticatable $user): string
    {
        if (! $user instanceof Authenticatable) {
            return 'unknown';
        }

        return (string) ($user->name ?? $user->email ?? $user->getAuthIdentifier());
    }
}
