<?php

namespace App\Providers;

use App\Livewire\UpdatePassword;
use App\Models\Courier;
use App\Models\DeliveryTracking;
use App\Models\Inventory;
use App\Models\InventoryItem;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\ProgramTransaction;
use App\Models\Role;
use App\Models\SavingTransaction;
use App\Models\SavingWithdrawal;
use App\Models\User as AppUser;
use App\Observers\CourierObserver;
use App\Observers\DeliveryTrackingObserver;
use App\Observers\InventoryItemObserver;
use App\Observers\InventoryObserver;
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
use BezhanSalleh\PanelSwitch\PanelSwitch;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Facades\FilamentAsset;
use Flux\AssetManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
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
                ->panels(fn (): array => collect(Filament::getPanels())
                    ->filter(function ($panel): bool {
                        $user = Auth::user();

                        return $user instanceof AppUser
                            ? $user->canAccessPanel($panel)
                            : false;
                    })
                    ->keys()
                    ->values()
                    ->all())
                ->simple()
                ->labels([
                    'admin' => 'Panel Admin KDKMP',
                    'superadmin' => 'Panel Superadmin KDKMP',
                    'koperasi' => 'Panel Admin Koperasi Umum',
                    'superadmin-umum' => 'Panel Superadmin Koperasi Umum',
                ])
                ->icons([
                    // KDKMP: ikon sama untuk admin & superadmin
                    'admin' => 'heroicon-o-building-office-2',
                    'superadmin' => 'heroicon-o-building-office-2',
                    // Koperasi umum: ikon sama untuk admin & superadmin
                    'koperasi' => 'heroicon-o-building-storefront',
                    'superadmin-umum' => 'heroicon-o-building-storefront',
                ])
                ->sort();
        });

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
     * register Livewire and Flux routes under that subpath and ensure script URLs include it.
     */
    protected function configureLivewireAndFluxSubpath(): void
    {
        $subpath = $this->applicationSubpath();

        if ($subpath === '') {
            return;
        }

        $prefix = '/'.$subpath;

        // Livewire: script and update routes must be under the subpath
        Livewire::setScriptRoute(function ($handle) use ($prefix) {
            return Route::get($prefix.'/livewire/livewire.js', $handle);
        });
        Livewire::setUpdateRoute(function ($handle) use ($prefix) {
            return Route::post($prefix.'/livewire/update', $handle);
        });

        // Flux: register asset routes under the subpath (Flux only registers /flux/* by default)
        Route::prefix($subpath)->group(function () {
            Route::get('/flux/flux.js', [AssetManager::class, 'fluxJs']);
            Route::get('/flux/flux.min.js', [AssetManager::class, 'fluxMinJs']);
            Route::get('/flux/editor.css', [AssetManager::class, 'editorCss']);
            Route::get('/flux/editor.js', [AssetManager::class, 'editorJs']);
            Route::get('/flux/editor.min.js', [AssetManager::class, 'editorMinJs']);
        });

        // Override @fluxScripts so script src uses full URL (including subpath) instead of hardcoded /flux/flux.js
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
            return Limit::perMinute(5)->by($request->ip());
        });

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
    }
}
