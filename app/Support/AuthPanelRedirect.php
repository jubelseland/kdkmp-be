<?php

namespace App\Support;

use App\Enums\CooperativeType;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

final class AuthPanelRedirect
{
    public static function urlFor(User $user, ?Request $request = null): string
    {
        $request ??= request();

        if ($user->isPimpinan()) {
            return Filament::getPanel('pimpinan')->getUrl();
        }

        if ($user->isOps()) {
            return Filament::getPanel('ops')->getUrl();
        }

        if ($user->canAccessDinasWorkspace()) {
            return Filament::getPanel('superadmin')->getUrl();
        }

        if ($request->routeIs('portal.kdkmp.*')) {
            return Filament::getPanel('admin')->getUrl();
        }

        if ($request->routeIs('portal.general.*')) {
            return Filament::getPanel('koperasi')->getUrl();
        }

        return $user->cooperative?->type === CooperativeType::Umum
            ? Filament::getPanel('koperasi')->getUrl()
            : Filament::getPanel('admin')->getUrl();
    }
}
