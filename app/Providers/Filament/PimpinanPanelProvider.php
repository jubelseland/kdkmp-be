<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pimpinan\Pages\Dashboard;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Http\Middleware\EnsurePanelIsOpen;
use App\Http\Middleware\SetPermissionTeam;
use App\Livewire\Actions\Logout;
use App\Livewire\UpdatePassword;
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

class PimpinanPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('pimpinan')
            ->path('pimpinan')
            ->loginRouteSlug('login')
            ->spa()
            ->spaUrlExceptions(fn (): array => PanelSpaExceptions::for('pimpinan'))
            ->sidebarCollapsibleOnDesktop()
            ->darkMode()
            ->defaultThemeMode(ThemeMode::Light)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->brandName('Pimpinan')
            ->homeUrl(fn (): string => Logout::homeUrlWithTrailingSlash())
            ->brandLogo(Brand::panelLogo('assets/logos/logo-dashboard-kdkmp.png'))
            ->brandLogoHeight('3rem')
            ->favicon(Brand::favicon())
            ->colors([
                'primary' => Brand::primaryColor(Color::Red),
            ])
            ->discoverPages(in: app_path('Filament/Pimpinan/Pages'), for: 'App\\Filament\\Pimpinan\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->resources([
                CooperativeResource::class,
                MonitoringResource::class,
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
            ->middleware([
                SetPermissionTeam::class,
            ], isPersistent: true)
            ->plugins([
                GlobalSearchModalPlugin::make(),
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
