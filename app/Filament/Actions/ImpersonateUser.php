<?php

namespace App\Filament\Actions;

use App\Models\User;
use App\Support\ImpersonationRedirect;
use Filament\Facades\Filament;
use STS\FilamentImpersonate\Actions\Impersonate;

final class ImpersonateUser
{
    public static function make(): Impersonate
    {
        return Impersonate::make()
            ->label('Masuk sebagai pengguna')
            ->redirectTo(fn (?User $record): string => ImpersonationRedirect::urlFor($record))
            ->backTo(fn (): string => Filament::getCurrentPanel()?->getUrl() ?? Filament::getPanel('superadmin')->getUrl())
            ->withoutSpa();
    }
}
