<?php

namespace App\Providers;

use App\Models\Loan;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SavingTransaction;
use App\Models\SavingWithdrawal;
use App\Observers\LoanObserver;
use App\Observers\LoanPaymentObserver;
use App\Observers\OrderObserver;
use App\Observers\SavingTransactionObserver;
use App\Observers\SavingWithdrawalObserver;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;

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
        Loan::observe(LoanObserver::class);
        \App\Models\LoanPayment::observe(LoanPaymentObserver::class);
        Order::observe(OrderObserver::class);
        SavingTransaction::observe(SavingTransactionObserver::class);
        SavingWithdrawal::observe(SavingWithdrawalObserver::class);

        // Super admin bypass untuk semua permissions
        Gate::before(function ($user, $ability) {
            if ($user && $user->isSuperAdmin()) {
                return true;
            }
        });
    }
}
