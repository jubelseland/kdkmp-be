<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pages\HomePage;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\ChartOfAccounts\ChartOfAccountResource;
use App\Filament\Resources\CooperativeDocumentTypes\CooperativeDocumentTypeResource;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Filament\Resources\Districts\DistrictResource;
use App\Filament\Resources\ProgramTypes\ProgramTypeResource;
use App\Filament\Resources\Provinces\ProvinceResource;
use App\Filament\Resources\Regencies\RegencyResource;
use App\Filament\Resources\ReportingPeriods\ReportingPeriodResource;
use App\Filament\Resources\ShuAllocationTypes\ShuAllocationTypeResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Villages\VillageResource;
use App\Filament\Superadmin\Pages\Dashboard;
use App\Http\Middleware\SetPermissionTeam;
use App\Livewire\UpdatePassword;
use App\Onboarding\CooperativeOnboarding;
use App\Support\PanelSpaExceptions;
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
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Colors\Color;
use Filament\Tables\Table;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Jeffgreco13\FilamentBreezy\BreezyCore;
use Jeffgreco13\FilamentBreezy\Pages\MyProfilePage;
use MortalKiller\FilamentSkeletonLoading\SkeletonLoadingPlugin;

class SuperadminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('superadmin')
            ->path('dinas')
            ->loginRouteSlug('login')
            ->sidebarCollapsibleOnDesktop()
            ->spa()
            ->spaUrlExceptions(fn (): array => PanelSpaExceptions::for('superadmin'))
            ->darkMode()
            ->defaultThemeMode(ThemeMode::Light)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->brandName('Dinas')
            ->brandLogo(asset('assets/logos/logo-dashboard-kdkmp.png'))
            ->brandLogoHeight('3rem')
            ->favicon(asset('assets/icons/favicon-maskot-32.png'))
            ->colors([
                'primary' => Color::Red,
            ])
            ->navigationGroups([
                NavigationGroup::make()->label('Manajemen Pengguna'),
                NavigationGroup::make()
                    ->label('Integrasi SIMKOPDES')
                    ->icon('heroicon-o-cloud-arrow-up'),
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
                UserResource::class,
                CooperativeResource::class,
                MonitoringResource::class,
                ArticleResource::class,
                ProgramTypeResource::class,
                ChartOfAccountResource::class,
                ShuAllocationTypeResource::class,
                ProvinceResource::class,
                RegencyResource::class,
                DistrictResource::class,
                VillageResource::class,
                ReportingPeriodResource::class,
                CooperativeDocumentTypeResource::class,
            ])
            ->discoverResources(in: app_path('Filament/Superadmin/Resources'), for: 'App\Filament\Superadmin\Resources')
            ->discoverPages(in: app_path('Filament/Superadmin/Pages'), for: 'App\Filament\Superadmin\Pages')
            ->pages([
                Dashboard::class,
                HomePage::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Superadmin/Widgets'), for: 'App\Filament\Superadmin\Widgets')
            ->widgets([
                AccountWidget::class,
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
            ->middleware([
                SetPermissionTeam::class,
            ], isPersistent: true)
            ->plugins([
                GlobalSearchModalPlugin::make(),
                CooperativeOnboarding::forAuthoringPanel(),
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
            ->plugin(
                SkeletonLoadingPlugin::make()
                    ->deferTables(fn (Table $table): bool => $table->getLivewire() instanceof ListRecords)
                    ->showSkeletonsOnTableUpdate()
            )
            ->databaseNotifications()
            ->databaseNotificationsPolling('120s')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->databaseTransactions();
    }
}
