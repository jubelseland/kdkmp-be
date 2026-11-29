<?php

namespace App\Providers\Filament;

use AchyutN\FilamentLogViewer\FilamentLogViewer;
use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Http\Middleware\SetPermissionTeam;
use App\Livewire\UpdatePassword;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\PanelSpaExceptions;
use App\Support\SafePermission;
use CharrafiMed\GlobalSearchModal\GlobalSearchModalPlugin;
use Filament\Actions\Action;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Jeffgreco13\FilamentBreezy\BreezyCore;
use Jeffgreco13\FilamentBreezy\Pages\MyProfilePage;
use MortalKiller\FilamentSkeletonLoading\SkeletonLoadingPlugin;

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
            ->darkMode()
            ->defaultThemeMode(ThemeMode::Light)
            ->spa()
            ->spaUrlExceptions(fn (): array => [
                '*/pos',
                ...PanelSpaExceptions::for('admin'),
            ])
            ->brandName('Koperasi Merah Putih')
            ->brandLogo(asset('assets/logos/logo-dashboard-kdkmp.png'))
            ->brandLogoHeight('3rem')
            ->favicon(asset('assets/icons/favicon-maskot-32.png'))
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
                    ->label('Log & Aktivitas')
                    ->icon('heroicon-o-clipboard-document-list'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->resources([
                config('filament-logger.activity_resource'),
            ])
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
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->tenantMiddleware([
                SetPermissionTeam::class,
            ], isPersistent: true)
            ->plugin(SkeletonLoadingPlugin::make())
            ->databaseNotifications()
            ->databaseNotificationsPolling('120s')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->databaseTransactions()
            ->plugins([
                GlobalSearchModalPlugin::make(),
                FilamentLogViewer::make()
                    ->navigationLabel('Log Aplikasi')
                    ->navigationGroup('Log & Aktivitas')
                    ->navigationSort(20)
                    ->authorize(function (): bool {
                        $user = Auth::user();
                        if (! $user instanceof User) {
                            return false;
                        }

                        return SafePermission::userCanAny($user, [
                            'View:LogTable',
                            'View:LogViewer',
                        ]);
                    }),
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
                'logout' => fn (Action $action) => $action
                    ->label('Keluar')
                    ->url(route('logout')),
                Action::make('settings')
                    ->label('Pengaturan')
                    ->url(fn (): string => MyProfilePage::getUrl())
                    ->icon('heroicon-o-cog-6-tooth'),
            ])
            ->topbar(! request()->is('*/pos'))
            ->navigation(! request()->is('*/pos'));
    }
}
