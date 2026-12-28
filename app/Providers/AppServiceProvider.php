<?php

namespace App\Providers;

use App\Filament\Navigation\PanelNavigationManager;
use App\Listeners\LogImpersonationActivity;
use App\Livewire\UpdatePassword;
use App\Models\Activity;
use App\Models\Article;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoringFindingSubmission;
use App\Models\Courier;
use App\Models\CourierEducationContent;
use App\Models\CourierWithdrawal;
use App\Models\DeliveryTracking;
use App\Models\Inventory;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Models\Member;
use App\Models\MemberResignation;
use App\Models\Order;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\PaymentGatewayReconciliation;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\ProgramObligation;
use App\Models\ProgramTransaction;
use App\Models\Role;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingWithdrawal;
use App\Models\ShuDistribution;
use App\Models\SimkopdesOutbox;
use App\Models\User as AppUser;
use App\Observers\CooperativeObserver;
use App\Observers\CourierObserver;
use App\Observers\DeliveryTrackingObserver;
use App\Observers\InventoryItemObserver;
use App\Observers\InventoryObserver;
use App\Observers\JournalEntryObserver;
use App\Observers\LoanObserver;
use App\Observers\LoanPaymentObserver;
use App\Observers\OrderObserver;
use App\Observers\PaymentMethodObserver;
use App\Observers\PosTransactionDetailObserver;
use App\Observers\PosTransactionObserver;
use App\Observers\ProductObserver;
use App\Observers\ProgramTransactionObserver;
use App\Observers\SavingTransactionObserver;
use App\Observers\SavingWithdrawalObserver;
use App\Onboarding\CooperativeOnboarding;
use App\Policies\ActivityPolicy;
use App\Support\Brand;
use App\Support\DateRangeQueryMacros;
use App\Support\Health\ActivityLogGrowthCheck;
use App\Support\Health\SimkopdesOutboxFailedCheck;
use App\Support\IndonesianActivityWidgets;
use App\Support\NavigationBadgeCache;
use App\Support\PanelSwitchMenu;
use App\Support\PhoneNumber;
use BezhanSalleh\PanelSwitch\PanelSwitch;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationManager;
use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use MrAdder\FilamentLogger\Support\ActivityDisplay;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DatabaseConnectionCountCheck;
use Spatie\Health\Checks\Checks\DatabaseTableSizeCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\EnvironmentCheck;
use Spatie\Health\Checks\Checks\OptimizedAppCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Facades\Health;
use Spatie\Permission\PermissionRegistrar;
use STS\FilamentImpersonate\Events\EnterImpersonation;
use STS\FilamentImpersonate\Events\LeaveImpersonation;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Susunan menu panel pengelola koperasi (lihat CooperativeMenu).
        $this->app->scoped(NavigationManager::class, fn (): NavigationManager => new PanelNavigationManager);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerBrandViews();

        Model::preventLazyLoading(! $this->app->isProduction());

        // Saat keluar, hapus salinan halaman kasir dan katalog offline dari perangkat (lihat pos-offline-logout.js).
        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            fn (): string => view('filament.pos.offline-logout-script')->render(),
        );

        DateRangeQueryMacros::register();

        FilamentAsset::register([
            AlpineComponent::make(
                'filament-google-maps-widget-kdmp',
                resource_path('js/filament-google-maps-widget-kdmp.js'),
            ),
        ], 'cheesegrits/filament-google-maps');

        app(PermissionRegistrar::class)
            ->setPermissionClass(Permission::class)
            ->setRoleClass(Role::class);

        // Register model observers
        Cooperative::observe(CooperativeObserver::class);
        Courier::observe(CourierObserver::class);
        DeliveryTracking::observe(DeliveryTrackingObserver::class);
        Loan::observe(LoanObserver::class);
        LoanPayment::observe(LoanPaymentObserver::class);
        Order::observe(OrderObserver::class);
        PaymentMethod::observe(PaymentMethodObserver::class);
        SavingTransaction::observe(SavingTransactionObserver::class);
        SavingWithdrawal::observe(SavingWithdrawalObserver::class);
        Product::observe(ProductObserver::class);
        Inventory::observe(InventoryObserver::class);
        InventoryItem::observe(InventoryItemObserver::class);
        PosTransaction::observe(PosTransactionObserver::class);
        PosTransactionDetail::observe(PosTransactionDetailObserver::class);
        ProgramTransaction::observe(ProgramTransactionObserver::class);
        JournalEntry::observe(JournalEntryObserver::class);

        $this->registerNavigationBadgeCacheFlushing();

        Gate::policy(Activity::class, ActivityPolicy::class);

        ActivityDisplay::widgetsUsing(IndonesianActivityWidgets::replace(...));

        CooperativeOnboarding::configureAuthoringLabels();

        Event::listen(EnterImpersonation::class, [LogImpersonationActivity::class, 'handleEnter']);
        Event::listen(LeaveImpersonation::class, [LogImpersonationActivity::class, 'handleLeave']);

        $this->configureHealthChecks();

        // Super admin bypass untuk semua permissions
        Gate::before(function ($user, $ability) {
            if ($user && $user->isSuperAdmin()) {
                return true;
            }
        });

        // Configure rate limiters
        $this->configureRateLimiting();

        PanelSwitch::configureUsing(function (PanelSwitch $panelSwitch): void {
            $panelSwitch
                ->panels(fn (): array => PanelSwitchMenu::sort(collect(Filament::getPanels())
                    ->filter(function ($panel): bool {
                        $user = Auth::user();

                        return $user instanceof AppUser
                            ? $user->canAccessPanel($panel)
                            : false;
                    })
                    ->keys()
                    ->all()))
                ->simple()
                ->labels(PanelSwitchMenu::labels())
                ->icons(PanelSwitchMenu::icons());
        });

        $this->registerSimkopdesFilamentTopbarBadge();
        $this->registerBrandShellColor();
        $this->registerCollapsedSidebarGroups();
        $this->registerSidebarFooter();
        $this->registerScrollbarAutohide();

        // Override Breezy UpdatePassword component dengan komponen custom kita
        // Menggunakan event ServingFilament untuk override setelah plugin boot
        Event::listen(ServingFilament::class, function () {
            // Override component setelah Breezy mendaftarkannya
            Livewire::component('update_password', UpdatePassword::class);
        });

        // Force HTTPS for production and development environments
        if ($this->app->environment('production') || $this->app->environment('development')) {
            URL::forceScheme('https');
        }
        // Force the root URL to the configured app.url
        $url = $this->app['url'];
        $url->forceRootUrl(config('app.url'));

        $this->configureLivewireAndFluxSubpath();
    }

    /**
     * When the app is served from a subpath (e.g. APP_URL=https://domain.com/kdkmp),
     * ensure Livewire and Flux asset URLs include the subpath.
     *
     * forceRootUrl (set in boot()) already makes url() / asset() include the subpath,
     * so Livewire and Flux default routes (/livewire/livewire.js, /flux/flux.js, etc.)
     * work as-is — the reverse proxy strips the prefix before requests reach Laravel.
     *
     * We only need to override @fluxScripts so the <script src> uses the full APP_URL
     * instead of Flux's hardcoded relative /flux/flux.js path.
     */
    protected function configureLivewireAndFluxSubpath(): void
    {
        if ($this->applicationSubpath() === '') {
            return;
        }

        // Override Livewire script directives AFTER all providers boot so ours wins over Livewire's.
        // Needed when APP_URL has a subpath: forceRootUrl causes toRoute(..., false) to embed the
        // subpath, then url() prepends it again → doubled data-update-uri.
        $this->app->booted(function () {
            if ($this->applicationSubpath() === '') {
                return;
            }
            Blade::directive('livewireScripts', function () {
                return "<?php echo app(\App\Support\LivewireScriptsWithSubpath::class)->scripts(); ?>";
            });
            Blade::directive('livewireScriptConfig', function () {
                return "<?php echo app(\App\Support\LivewireScriptsWithSubpath::class)->scriptConfig(); ?>";
            });
        });

        // Override @fluxScripts so script src uses full URL (including subpath)
        Blade::directive('fluxScripts', function ($expression) {
            return "<?php echo app(\App\Support\FluxScriptsWithSubpath::class)->render(); ?>";
        });
    }

    /**
     * Subpath segment from APP_URL (e.g. "kdkmp" when APP_URL is https://domain.com/kdkmp).
     */
    protected function applicationSubpath(): string
    {
        $path = parse_url(config('app.url'), PHP_URL_PATH);
        if ($path === null || $path === '' || $path === '/') {
            return '';
        }

        return trim($path, '/');
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        // General API rate limiter - 60 requests per minute
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Auth endpoints - 5 login attempts per minute
        RateLimiter::for('auth', function (Request $request) {
            $limits = [Limit::perMinute(5)->by($request->ip())];

            // Batas per akun: nomor anggota berurutan dan OTP pendek, jadi ganti IP tidak cukup untuk lolos.
            $identifier = $request->input('login') ?? $request->input('email') ?? $request->input('phone');

            if (is_string($identifier) && $identifier !== '') {
                $limits[] = Limit::perMinute(5)->by('id:'.(PhoneNumber::normalize($identifier) ?? mb_strtolower($identifier)));
            }

            return $limits;
        });

        // OTP pendaftaran bersifat publik dan berbiaya. Batas per IP dibuat longgar karena warga
        // sering mendaftar bersama lewat satu Wi-Fi; batas per nomor ada di PhoneVerificationService.
        RateLimiter::for('registration-otp', fn (Request $request): array => [
            Limit::perMinute(15)->by('menit:'.$request->ip()),
            Limit::perHour(120)->by('jam:'.$request->ip()),
        ]);

        // Transaction endpoints (deposit, withdrawal, loan payment) - 10 per minute
        RateLimiter::for('transactions', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        // Order checkout - 5 per minute
        RateLimiter::for('checkout', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });

        // File uploads - 20 per minute
        RateLimiter::for('uploads', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->id ?: $request->ip());
        });

        // Geocoding (external provider) - 20 per minute
        RateLimiter::for('geocoding', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->id ?: $request->ip());
        });

        // SIMKOPDES inbound callbacks (§6)
        RateLimiter::for('simkopdes-inbound', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });

        RateLimiter::for('btn-va-callback', function (Request $request) {
            return Limit::perMinute(max(1, (int) config('services.btn.callback_throttle_per_minute', 120)))
                ->by($request->ip());
        });
    }

    protected function configureHealthChecks(): void
    {
        /** @var list<Check> $checks */
        $checks = [
            OptimizedAppCheck::new(),
            DebugModeCheck::new(),
            EnvironmentCheck::new()
                ->expectEnvironment(app()->environment()),
            DatabaseCheck::new(),
            ...$this->databaseHealthChecks(),
            ActivityLogGrowthCheck::new()
                ->label('Pertumbuhan Activity Log')
                ->warnWhenRowsPerDayAbove(20000)
                ->failWhenRowsPerDayAbove(50000),
            SimkopdesOutboxFailedCheck::new()
                ->label('Outbox SIMKOPDES Gagal')
                ->warnWhenFailedMoreThan(0)
                ->failWhenFailedMoreThan(50),
            CacheCheck::new(),
            ScheduleCheck::new()
                ->label('Scheduler (Cron)')
                ->heartbeatMaxAgeInMinutes(2),
        ];

        if ($this->applicationUsesRedis()) {
            $checks[] = RedisCheck::new()
                ->connectionName('default')
                ->label('Redis');
        }

        if (config('queue.default') !== 'sync') {
            $checks[] = QueueCheck::new()
                ->label('Queue Worker')
                ->failWhenHealthJobTakesLongerThanMinutes(10);
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            $checks[] = UsedDiskSpaceCheck::new()
                ->label('Ruang Disk')
                ->warnWhenUsedSpaceIsAbovePercentage(70)
                ->failWhenUsedSpaceIsAbovePercentage(90);
        }

        Health::checks($checks);
    }

    protected function applicationUsesRedis(): bool
    {
        return config('cache.default') === 'redis'
            || config('queue.default') === 'redis'
            || config('session.driver') === 'redis';
    }

    /**
     * @return list<Check>
     */
    protected function databaseHealthChecks(): array
    {
        if (! $this->databaseSupportsHealthMetrics()) {
            return [];
        }

        return [
            DatabaseConnectionCountCheck::new()
                ->label('Database Connection Count')
                ->warnWhenMoreConnectionsThan(30)
                ->failWhenMoreConnectionsThan(50),
            DatabaseTableSizeCheck::new()
                ->label('Database Table Size')
                ->table(config('activitylog.table_name', 'activity_log'), 512)
                ->table('orders', 512)
                ->table('order_details', 1024)
                ->table('pos_transactions', 512)
                ->table('pos_transaction_details', 1024)
                ->table('journal_entries', 512)
                ->table('journal_entry_details', 1024)
                ->table('health_check_result_history_items', 128)
                ->table('jobs', 256)
                ->table('failed_jobs', 128),
        ];
    }

    protected function databaseSupportsHealthMetrics(): bool
    {
        $driver = config('database.connections.'.config('database.default').'.driver');

        return in_array($driver, ['mysql', 'mariadb', 'pgsql'], true);
    }

    /**
     * Model yang dihitung oleh badge navigasi ber-cache (CachesNavigationBadgeCount).
     * Badge langsung dihitung ulang setelah salah satu model ini disimpan/dihapus/di-restore.
     */
    protected function registerNavigationBadgeCacheFlushing(): void
    {
        NavigationBadgeCache::flushWhenModelsChange([
            Article::class,
            CooperativeMonitoringFindingSubmission::class,
            CourierEducationContent::class,
            CourierWithdrawal::class,
            JournalEntry::class,
            Loan::class,
            LoanPayment::class,
            LoanSchedule::class,
            Member::class,
            MemberResignation::class,
            PaymentGatewayCallbackEvent::class,
            PaymentGatewayReconciliation::class,
            ProgramObligation::class,
            ProgramTransaction::class,
            SavingObligation::class,
            SavingTransaction::class,
            SavingWithdrawal::class,
            ShuDistribution::class,
            SimkopdesOutbox::class,
            AppUser::class,
        ]);
    }

    /**
     * Grup menu samping semua panel terlipat secara bawaan, kecuali grup halaman aktif.
     */
    protected function registerCollapsedSidebarGroups(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::SIDEBAR_NAV_END,
            fn (): string => view('filament.sidebar.collapse-groups')->render(),
        );
    }

    /**
     * Tombol lipat menu dan pencarian menu di bagian bawah menu samping semua panel.
     */
    protected function registerSidebarFooter(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::SIDEBAR_FOOTER,
            fn (): string => view('filament.sidebar.footer')->render(),
        );
    }

    /**
     * Menandai area yang sedang di-scroll agar scrollbar hanya tampil saat dipakai.
     */
    protected function registerScrollbarAutohide(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            fn (): string => view('filament.hooks.scrollbar-autohide')->render(),
        );
    }

    /**
     * View milik brand aktif didahulukan; yang tidak disediakan brand jatuh ke resources/views.
     */
    protected function registerBrandViews(): void
    {
        if (($path = Brand::viewPath()) === null) {
            return;
        }

        config(['view.paths' => [$path, ...config('view.paths')]]);
        View::getFinder()->prependLocation($path);
    }

    /**
     * Warna bingkai panel milik brand aktif; tema bawaan dipakai bila brand tidak menentukannya.
     */
    protected function registerBrandShellColor(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): string => ($color = Brand::shellColor()) === null
                ? ''
                : '<style>html .fi-body.fi-body{--app-shell-color:'.e($color).'}</style>',
        );
    }

    protected function registerSimkopdesFilamentTopbarBadge(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
            function (): string {
                $panel = Filament::getCurrentPanel();

                if (! Brand::showsSimkopdesBadge() || ! $panel || ! in_array($panel->getId(), ['admin', 'superadmin'], true)) {
                    return '';
                }

                if (! $panel->hasTopbar()) {
                    return '';
                }

                return view('filament.topbar.simkopdes-integration')->render();
            },
        );
    }
}
