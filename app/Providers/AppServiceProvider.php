<?php

namespace App\Providers;

use BezhanSalleh\PanelSwitch\PanelSwitch;
use App\Models\DeliveryTracking;
use App\Models\Inventory;
use App\Models\InventoryItem;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Loan;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Courier;
use App\Models\LoanPayment;
use App\Models\Role;
use App\Models\SavingTransaction;
use App\Models\SavingWithdrawal;
use App\Models\ProgramTransaction;
use App\Models\User as AppUser;
use App\Observers\CourierObserver;
use App\Observers\DeliveryTrackingObserver;
use App\Observers\InventoryObserver;
use App\Observers\InventoryItemObserver;
use App\Observers\PosTransactionObserver;
use App\Observers\PosTransactionDetailObserver;
use App\Observers\LoanObserver;
use App\Observers\LoanPaymentObserver;
use App\Observers\OrderObserver;
use App\Observers\PaymentMethodObserver;
use App\Observers\ProductObserver;
use App\Observers\SavingTransactionObserver;
use App\Observers\SavingWithdrawalObserver;
use App\Observers\ProgramTransactionObserver;
use Filament\Facades\Filament;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Livewire\Livewire;
use App\Livewire\UpdatePassword;
use Illuminate\Support\Facades\Event;
use Filament\Events\ServingFilament;
use Illuminate\Support\Facades\Log;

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
        app(\Spatie\Permission\PermissionRegistrar::class)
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
                    'superadmin' => 'Panel Superadmin',
                    'admin' => 'Panel Admin Koperasi',
                ])
                ->icons([
                    'superadmin' => 'heroicon-o-building-office-2',
                    'admin' => 'heroicon-o-squares-2x2',
                ])
                ->sort();
        });

        // Override Breezy UpdatePassword component dengan komponen custom kita
        // Menggunakan event ServingFilament untuk override setelah plugin boot
        Event::listen(ServingFilament::class, function () {
            // Override component setelah Breezy mendaftarkannya
            Livewire::component('update_password', UpdatePassword::class);
        });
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
