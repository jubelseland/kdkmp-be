<?php

namespace App\Providers\Filament;

use AchyutN\FilamentLogViewer\FilamentLogViewer;
use App\Filament\Pages\HomePage;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\ChartOfAccounts\ChartOfAccountResource;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Districts\DistrictResource;
use App\Filament\Resources\ProgramTypes\ProgramTypeResource;
use App\Filament\Resources\Provinces\ProvinceResource;
use App\Filament\Resources\Regencies\RegencyResource;
use App\Filament\Resources\ShuAllocationTypes\ShuAllocationTypeResource;
use App\Filament\Resources\Villages\VillageResource;
use App\Filament\Superadmin\Resources\AdminVerifications\AdminVerificationResource;
use App\Filament\SuperadminUmum\Pages\Dashboard;
use App\Livewire\UpdatePassword;
use App\Models\User;
use App\Support\SafePermission;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use CharrafiMed\GlobalSearchModal\GlobalSearchModalPlugin;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Jeffgreco13\FilamentBreezy\BreezyCore;
use Jeffgreco13\FilamentBreezy\Pages\MyProfilePage;

class SuperadminUmumPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('superadmin-umum')
            ->path('superadmin-umum')
            ->loginRouteSlug('login')
            ->sidebarCollapsibleOnDesktop()
            // ->spa()
            ->darkMode(false)
            ->viteTheme('resources/css/filament/koperasi/theme.css')
            ->brandName('Koperasi Umum - Superadmin')
            ->brandLogo(asset('assets/logos/logo-dashboard-eksisting.png'))
            ->brandLogoHeight('3rem')
            ->favicon(asset('assets/icons/favicon-maskot.svg'))
            ->colors([
                'primary' => Color::Violet,
            ])
            ->navigationGroups([
                NavigationGroup::make()->label('Manajemen Pengguna'),
                NavigationGroup::make()->label('Master Data'),
                NavigationGroup::make()->label('Sisa Hasil Usaha'),
                NavigationGroup::make()->label('Manajemen Koperasi'),
                NavigationGroup::make()->label('Program Tabungan'),
                NavigationGroup::make()
                    ->label('Data Wilayah')
                    ->icon('heroicon-o-map'),
                NavigationGroup::make()
                    ->label('Log & Aktivitas')
                    ->icon('heroicon-o-clipboard-document-list'),
            ])
            ->resources([
                config('filament-logger.activity_resource'),
                CooperativeResource::class,
                AdminVerificationResource::class,
                ArticleResource::class,
                ProgramTypeResource::class,
                ChartOfAccountResource::class,
                ShuAllocationTypeResource::class,
                ProvinceResource::class,
                RegencyResource::class,
                DistrictResource::class,
                VillageResource::class,
            ])
            ->discoverResources(in: app_path('Filament/SuperadminUmum/Resources'), for: 'App\Filament\SuperadminUmum\Resources')
            ->discoverPages(in: app_path('Filament/SuperadminUmum/Pages'), for: 'App\Filament\SuperadminUmum\Pages')
            ->pages([
                Dashboard::class,
                HomePage::class,
            ])
            ->discoverWidgets(in: app_path('Filament/SuperadminUmum/Widgets'), for: 'App\Filament\SuperadminUmum\Widgets')
            ->widgets([
                AccountWidget::class,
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
            ])
            ->plugins([
                GlobalSearchModalPlugin::make(),
                FilamentShieldPlugin::make()
                    ->scopeToTenant(false)
                    ->navigationGroup('Manajemen Pengguna'),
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
                        rules: [Password::default()->mixedCase()],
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
            ->databaseNotifications()
            ->databaseTransactions();
    }
}
