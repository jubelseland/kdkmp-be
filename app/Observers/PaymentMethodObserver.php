<?php

namespace App\Observers;

use App\Models\PaymentMethod;
use App\Services\CacheService;

class PaymentMethodObserver
{
    protected $cacheService;

    public function __construct(CacheService $cacheService)
    {
        $this->cacheService = $cacheService;
    }

    /**
     * Handle the PaymentMethod "created" event.
     */
    public function created(PaymentMethod $paymentMethod): void
    {
        $this->clearCache($paymentMethod);
    }

    /**
     * Handle the PaymentMethod "updated" event.
     */
    public function updated(PaymentMethod $paymentMethod): void
    {
        $this->clearCache($paymentMethod);
    }

    /**
     * Handle the PaymentMethod "deleted" event.
     */
    public function deleted(PaymentMethod $paymentMethod): void
    {
        $this->clearCache($paymentMethod);
    }

    /**
     * Handle the PaymentMethod "restored" event.
     */
    public function restored(PaymentMethod $paymentMethod): void
    {
        $this->clearCache($paymentMethod);
    }

    /**
     * Handle the PaymentMethod "force deleted" event.
     */
    public function forceDeleted(PaymentMethod $paymentMethod): void
    {
        $this->clearCache($paymentMethod);
    }

    /**
     * Clear payment method cache for the cooperative
     */
    protected function clearCache(PaymentMethod $paymentMethod): void
    {
        if ($paymentMethod->cooperative_id) {
            $this->cacheService->clearCooperativeCache($paymentMethod->cooperative_id);
        }
    }
}

