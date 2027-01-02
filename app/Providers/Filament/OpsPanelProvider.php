<?php

namespace App\Providers\Filament;

use AchyutN\FilamentLogViewer\FilamentLogViewer;
use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Navigation\PlatformMenu;
use App\Filament\Ops\Pages\Backups;
use App\Filament\Ops\Pages\Dashboard;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\UserResource;
use App\Http\Middleware\SetPermissionTeam;
use App\Livewire\Actions\Logout;
use App\Livewire\UpdatePassword;
use App\Models\User;
use App\Onboarding\CooperativeOnboarding;
use App\Support\Brand;
use App\Support\PanelSpaExceptions;
use App\Support\UploadHelper;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use CharrafiMed\GlobalSearchModal\GlobalSearchModalPlugin;
use Filament\Actions\Action;
use Filament\Enums\ThemeMode;
use Filament\Forms\Components\FileUpload;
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
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Jeffgreco13\FilamentBreezy\BreezyCore;
use Jeffgreco13\FilamentBreezy\Pages\MyProfilePage;
use MortalKiller\FilamentSkeletonLoading\SkeletonLoadingPlugin;
use ShuvroRoy\FilamentSpatieLaravelBackup\FilamentSpatieLaravelBackupPlugin;
use ShuvroRoy\FilamentSpatieLaravelHealth\FilamentSpatieLaravelHealthPlugin;

class OpsPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('ops')
            ->path('ops')
            ->loginRouteSlug('login')
            ->spa()
            ->spaUrlExceptions(fn (): array => PanelSpaExceptions::for('ops'))
            ->sidebarCollapsibleOnDesktop()
            ->darkMode()
            ->defaultThemeMode(ThemeMode::Light)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->brandName('Ops')
            ->homeUrl(fn (): string => Logout::homeUrlWithTrailingSlash())
            ->brandLogo(Brand::panelLogo('assets/logos/logo-dashboard-kdkmp.png'))
            ->brandLogoHeight('3rem')
            ->favicon(Brand::favicon())
            ->colors([
                'primary' => Brand::primaryColor(Color::Red),
            ])
            ->navigationGroups([
                ...PlatformMenu::leadingGroups(),
                NavigationGroup::make()->label('Manajemen Pengguna'),
                ...PlatformMenu::trailingGroups(),
                NavigationGroup::make()->label('Pembayaran VA'),
                NavigationGroup::make()
                    ->label('Integrasi SIMKOPDES')
                    ->icon('heroicon-o-cloud-arrow-up'),
                NavigationGroup::make()->label(CooperativeOnboarding::AUTHORING_NAVIGATION_GROUP),
                NavigationGroup::make()
                    ->label('Log & Aktivitas')
                    ->icon('heroicon-o-clipboard-document-list'),
            ])
            ->discoverPages(in: app_path('Filament/Ops/Pages'), for: 'App\\Filament\\Ops\\Pages')
            ->pages([
                Dashboard::class,
            ])
            // Menu teknis platform (pembayaran VA, integrasi SIMKOPDES) yang hanya untuk Ops.
            ->discoverResources(in: app_path('Filament/Ops/Resources'), for: 'App\\Filament\\Ops\\Resources')
            ->resources([
                UserResource::class,
                RoleResource::class,
                ...PlatformMenu::resources(),
            ])
            ->pages(PlatformMenu::clusters())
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
                FilamentShieldPlugin::make()
                    ->scopeToTenant(false)
                    ->navigationGroup('Manajemen Pengguna'),
                FilamentLogViewer::make()
                    ->navigationLabel('Log Aplikasi')
                    ->navigationGroup('Log & Aktivitas')
                    ->navigationSort(20)
                    ->authorize(fn (): bool => Auth::user() instanceof User && Auth::user()->isOps()),
                BreezyCore::make()
                    ->myProfile(
                        shouldRegisterUserMenu: true,
                        shouldRegisterNavigation: false,
                        hasAvatars: true,
                        slug: 'settings'
                    )
                    ->avatarUploadComponent(fn (FileUpload $fileUpload): FileUpload => $fileUpload->acceptedFileTypes(UploadHelper::IMAGE_TYPES))
                    ->myProfileComponents([
                        'update_password' => UpdatePassword::class,
                    ])
                    ->passwordUpdateRules(
                        rules: [Password::default()->mixedCase()],
                        requiresCurrentPassword: true
                    )
                    ->enableBrowserSessions(),
                FilamentSpatieLaravelHealthPlugin::make()
                    ->navigationLabel('Kesehatan Aplikasi')
                    ->navigationGroup('Log & Aktivitas')
                    ->navigationSort(15)
                    ->navigationIcon('heroicon-o-heart')
                    ->authorize(fn (): bool => Auth::user() instanceof User && Auth::user()->isOps()),
                FilamentSpatieLaravelBackupPlugin::make()
                    ->usingPage(Backups::class)
                    ->navigationLabel('Cadangan Aplikasi')
                    ->navigationGroup('Log & Aktivitas')
                    ->navigationSort(25)
                    ->navigationIcon('heroicon-o-circle-stack')
                    ->noTimeout()
                    ->authorize(fn (): bool => Auth::user() instanceof User && Auth::user()->isOps()),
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
