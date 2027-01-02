<?php

namespace App\Support;

use App\Enums\CooperativeType;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

final class AuthPanelRedirect
{
    /**
     * @param  'kdkmp'|'general'|null  $authPortal  Portal brand dari mount Livewire (route name hilang saat update AJAX).
     */
    public static function urlFor(User $user, ?Request $request = null, ?string $authPortal = null): string
    {
        $request ??= request();
        $authPortal ??= match (true) {
            $request->routeIs('portal.kdkmp.*') => 'kdkmp',
            $request->routeIs('portal.general.*') => 'general',
            default => null,
        };

        if ($user->isPimpinan()) {
            return Filament::getPanel('pimpinan')->getUrl();
        }

        if ($user->isOps()) {
            return Filament::getPanel('ops')->getUrl();
        }

        if ($user->canAccessDinasWorkspace()) {
            return Filament::getPanel(Brand::closesPanel('superadmin') ? 'superadmin-umum' : 'superadmin')->getUrl();
        }

        if ($authPortal === 'kdkmp' && ! Brand::closesPanel('admin')) {
            return Filament::getPanel('admin')->getUrl();
        }

        if ($authPortal === 'general') {
            return Filament::getPanel('koperasi')->getUrl();
        }

        return $user->cooperative?->type === CooperativeType::Umum
            ? Filament::getPanel('koperasi')->getUrl()
            : Filament::getPanel('admin')->getUrl();
    }
}
