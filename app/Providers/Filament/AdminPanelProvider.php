<?php

namespace App\Providers\Filament;

use AchyutN\FilamentLogViewer\FilamentLogViewer;
use App\Http\Middleware\SetPermissionsTeamId;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Jeffgreco13\FilamentBreezy\Pages\MyProfilePage;
use App\Models\Cooperative;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Muazzam\SlickScrollbar\SlickScrollbarPlugin;
use pxlrbt\FilamentEnvironmentIndicator\EnvironmentIndicatorPlugin;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use CharrafiMed\GlobalSearchModal\GlobalSearchModalPlugin;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Jeffgreco13\FilamentBreezy\BreezyCore;
use Illuminate\Validation\Rules\Password;
use App\Livewire\UpdatePassword;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->loginRouteSlug('login')
            ->registrationRouteSlug('register')
            ->tenant(Cooperative::class, slugAttribute: 'slug')
            ->searchableTenantMenu()
            ->sidebarCollapsibleOnDesktop()
            ->viteTheme('resources/css/filament/admin/theme.css')
            // ->spa()
            ->spaUrlExceptions([
                '*/pos'
            ])
            ->brandName('KDKMP APP')
            ->brandLogo(asset('assets/images/logo-dashboard.svg'))
            ->brandLogoHeight('3rem')
            ->favicon(asset('assets/images/favicon-maskot.svg'))
            ->colors([
                'primary' => Color::Red,
            ])
            ->navigationGroups([
                NavigationGroup::make()
                    ->label('Manajemen Koperasi'),
                NavigationGroup::make()
                    ->label('Simpanan')
                    ->icon('heroicon-o-banknotes'),
                NavigationGroup::make()
                    ->label('Pinjaman'),
                NavigationGroup::make()
                    ->label('Pengeluaran'),
                NavigationGroup::make()
                    ->label('Manajemen Produk'),
                NavigationGroup::make()
                    ->label('Point of Sale'),
                NavigationGroup::make()
                    ->label('Marketplace'),
                NavigationGroup::make()
                    ->label('Manajemen Kurir'),
                NavigationGroup::make()
                    ->label('Program Tabungan'),
                NavigationGroup::make()
                    ->label('Laporan Keuangan')
                    ->icon('heroicon-o-chart-bar'),
                NavigationGroup::make()
                    ->label('Sisa Hasil Usaha'),
                NavigationGroup::make()
                    ->label('Data Wilayah')
                    ->icon('heroicon-o-map'),
                NavigationGroup::make()
                    ->label('Manajemen Pengguna'),
                NavigationGroup::make()
                    ->label('System'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                // AccountWidget::class,
                // FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                SetPermissionsTeamId::class,
            ])
            ->databaseNotifications()
            ->databaseTransactions()
            ->plugins([
                GlobalSearchModalPlugin::make(),
                SlickScrollbarPlugin::make()
                    ->size('6px')                   // scrollbar width/height (default: 8px)
                    ->palette('primary')            // force panel palette ('primary' or 'secondary')
                    ->color(Color::Red)           // use a Filament palette (500 normal, 600 auto for hover)
                    ->hoverColor(Color::Red, 700),
                EnvironmentIndicatorPlugin::make()
                    // ->visible(fn() => auth()->user()?->can('see_indicator'))
                    ->color(fn() => match (app()->environment()) {
                        'production' => null,
                        'staging' => Color::Orange,
                        default => Color::Red,
                    })
                    ->showBadge(true)
                    ->showBorder(false)
                    ->badgePosition(PanelsRenderHook::TOPBAR_LOGO_BEFORE), // pick a custom shade
                FilamentShieldPlugin::make()
                    ->scopeToTenant(false)
                    ->navigationGroup('Manajemen Pengguna'),
                // FilamentLogViewer::make(),
                BreezyCore::make()
                    ->myProfile(
                        shouldRegisterUserMenu: true,
                        shouldRegisterNavigation: false,
                        hasAvatars: true,
                        slug: 'settings'
                    )
                    ->myProfileComponents([
                        'update_password' => UpdatePassword::class,
                    ])
                    ->passwordUpdateRules(
                        rules: [Password::default()->mixedCase()], // Minimal 8 karakter + huruf besar/kecil (tanpa cek data breach)
                        requiresCurrentPassword: true
                    )
                    ->enableBrowserSessions(),

            ])
            ->userMenuItems([
                'logout' => fn(Action $action) => $action
                    ->label('Keluar')
                    ->url(route('logout')),
                Action::make('settings')
                    ->label('Pengaturan')
                    ->url(fn(): string => MyProfilePage::getUrl())
                    ->icon('heroicon-o-cog-6-tooth'),
            ])
            ->topbar(!request()->is('*/pos'))
            ->navigation(!request()->is('*/pos'));
    }
}
