<?php

namespace App\Support;

use App\Enums\CooperativeType;
use App\Models\User;
use Filament\Facades\Filament;

class ImpersonationRedirect
{
    public static function urlFor(?User $user): string
    {
        if (! $user instanceof User) {
            return url('/');
        }

        $user->loadMissing('cooperative');

        $cooperative = $user->cooperative;
        $type = $cooperative?->type;

        if (! $cooperative || ! $type instanceof CooperativeType) {
            return url('/');
        }

        $panel = Filament::getPanel($type->panelId());

        return $panel->getUrl($cooperative)
            ?? $panel->getUrl()
            ?? url('/');
    }
}
