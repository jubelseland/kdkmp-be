<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Repositories\Contracts\LoanRepositoryInterface;
use App\Repositories\Contracts\SavingRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\LoanRepository;
use App\Repositories\SavingRepository;
use App\Repositories\OrderRepository;

class RepositoryServiceProvider extends ServiceProvider
{
  /**
   * Register services.
   */
  public function register(): void
  {
    // Bind repository interfaces to their implementations
    $this->app->bind(LoanRepositoryInterface::class, LoanRepository::class);
    $this->app->bind(SavingRepositoryInterface::class, SavingRepository::class);
    $this->app->bind(OrderRepositoryInterface::class, OrderRepository::class);
  }

  /**
   * Bootstrap services.
   */
  public function boot(): void
  {
    //
  }
}

