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
            return self::panelUrl('pimpinan');
        }

        if ($user->isOps()) {
            return Filament::getPanel('ops')->getUrl();
        }

        if ($user->canAccessDinasWorkspace()) {
            return self::panelUrl('superadmin');
        }

        if ($authPortal === 'kdkmp' && ! Brand::closesPanel('admin')) {
            return self::panelUrl('admin');
        }

        if ($authPortal === 'general') {
            return Filament::getPanel('koperasi')->getUrl();
        }

        return $user->cooperative?->type === CooperativeType::Umum
            ? Filament::getPanel('koperasi')->getUrl()
            : self::panelUrl('admin');
    }

    /**
     * Panel yang ditutup brand tidak punya halaman, jadi akunnya dikembalikan ke beranda.
     */
    private static function panelUrl(string $panelId): string
    {
        return Brand::closesPanel($panelId)
            ? route('home')
            : Filament::getPanel($panelId)->getUrl();
    }
}
