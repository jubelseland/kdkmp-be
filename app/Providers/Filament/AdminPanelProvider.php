<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Navigation\CooperativeMenu;
use App\Http\Middleware\EnsurePanelIsOpen;
use App\Http\Middleware\RejectClosedCooperative;
use App\Http\Middleware\SetPermissionTeam;
use App\Livewire\Actions\Logout;
use App\Livewire\UpdatePassword;
use App\Models\Cooperative;
use App\Onboarding\CooperativeOnboarding;
use App\Support\Brand;
use App\Support\PanelSpaExceptions;
use App\Support\UploadHelper;
use CharrafiMed\GlobalSearchModal\GlobalSearchModalPlugin;
use Filament\Actions\Action;
use Filament\Enums\ThemeMode;
use Filament\Forms\Components\FileUpload;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Colors\Color;
use Filament\Tables\Table;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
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
            // Peringatkan bila halaman formulir ditutup saat ada perubahan yang belum disimpan.
            ->unsavedChangesAlerts()
            ->spaUrlExceptions(fn (): array => [
                '*/pos',
                ...PanelSpaExceptions::for('admin'),
            ])
            ->brandName('Koperasi Merah Putih')
            ->homeUrl(fn (): string => Logout::homeUrlWithTrailingSlash())
            ->brandLogo(Brand::panelLogo('assets/logos/logo-dashboard-kdkmp.png'))
            ->brandLogoHeight('3rem')
            ->favicon(Brand::favicon())
            ->colors([
                'primary' => Brand::primaryColor(Color::Red),
            ])
            ->navigationGroups(CooperativeMenu::groups())
            ->navigationItems([CooperativeOnboarding::progressNavigationItem()])
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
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
                EnsurePanelIsOpen::class,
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
                RejectClosedCooperative::class,
            ], isPersistent: true)
            ->plugin(
                SkeletonLoadingPlugin::make()
                    ->deferTables(fn (Table $table): bool => $table->getLivewire() instanceof ListRecords)
                    ->showSkeletonsOnTableUpdate()
            )
            ->databaseNotifications()
            ->databaseNotificationsPolling('120s')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->databaseTransactions()
            ->plugins([
                GlobalSearchModalPlugin::make(),
                CooperativeOnboarding::forCooperativePanel(),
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
