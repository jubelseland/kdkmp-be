<?php

namespace App\Providers;

use App\Repositories\ArticleRepository;
use App\Repositories\CartRepository;
use App\Repositories\Contracts\ArticleRepositoryInterface;
use App\Repositories\Contracts\CartRepositoryInterface;
use App\Repositories\Contracts\CooperativeRepositoryInterface;
use App\Repositories\Contracts\CourierRepositoryInterface;
use App\Repositories\Contracts\LoanRepositoryInterface;
use App\Repositories\Contracts\MarketplaceRepositoryInterface;
use App\Repositories\Contracts\MemberAddressRepositoryInterface;
use App\Repositories\Contracts\MemberBankAccountRepositoryInterface;
use App\Repositories\Contracts\MemberResignationRepositoryInterface;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\PaymentMethodRepositoryInterface;
use App\Repositories\Contracts\ProgramRepositoryInterface;
use App\Repositories\Contracts\ReportRepositoryInterface;
use App\Repositories\Contracts\SavingRepositoryInterface;
use App\Repositories\Contracts\ShuRepositoryInterface;
use App\Repositories\CooperativeRepository;
use App\Repositories\CourierRepository;
use App\Repositories\LoanRepository;
use App\Repositories\MarketplaceRepository;
use App\Repositories\MemberAddressRepository;
use App\Repositories\MemberBankAccountRepository;
use App\Repositories\MemberResignationRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentMethodRepository;
use App\Repositories\ProgramRepository;
use App\Repositories\ReportRepository;
use App\Repositories\SavingRepository;
use App\Repositories\ShuRepository;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Bind repository interfaces to their implementations
        $this->app->bind(ArticleRepositoryInterface::class, ArticleRepository::class);
        $this->app->bind(CartRepositoryInterface::class, CartRepository::class);
        $this->app->bind(LoanRepositoryInterface::class, LoanRepository::class);
        $this->app->bind(SavingRepositoryInterface::class, SavingRepository::class);
        $this->app->bind(OrderRepositoryInterface::class, OrderRepository::class);
        $this->app->bind(CourierRepositoryInterface::class, CourierRepository::class);
        $this->app->bind(MarketplaceRepositoryInterface::class, MarketplaceRepository::class);
        $this->app->bind(ProgramRepositoryInterface::class, ProgramRepository::class);
        $this->app->bind(MemberAddressRepositoryInterface::class, MemberAddressRepository::class);
        $this->app->bind(MemberBankAccountRepositoryInterface::class, MemberBankAccountRepository::class);
        $this->app->bind(MemberResignationRepositoryInterface::class, MemberResignationRepository::class);
        $this->app->bind(ShuRepositoryInterface::class, ShuRepository::class);
        $this->app->bind(NotificationRepositoryInterface::class, NotificationRepository::class);
        $this->app->bind(CooperativeRepositoryInterface::class, CooperativeRepository::class);
        $this->app->bind(ReportRepositoryInterface::class, ReportRepository::class);
        $this->app->bind(PaymentMethodRepositoryInterface::class, PaymentMethodRepository::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
