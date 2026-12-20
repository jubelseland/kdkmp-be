<?php

namespace App\Observers;

use App\Enums\PaymentMode;
use App\Models\PaymentMethod;
use App\Services\CacheService;

class PaymentMethodObserver
{
    protected $cacheService;

    public function __construct(CacheService $cacheService)
    {
        $this->cacheService = $cacheService;
    }

    public function creating(PaymentMethod $paymentMethod): void
    {
        $this->normalizeAutomaticMethod($paymentMethod);
        $this->normalizeSavingBalanceScope($paymentMethod);
    }

    public function updating(PaymentMethod $paymentMethod): void
    {
        $this->normalizeAutomaticMethod($paymentMethod);
        $this->normalizeSavingBalanceScope($paymentMethod);
    }

    public function created(PaymentMethod $paymentMethod): void
    {
        $this->clearCache($paymentMethod);
    }

    public function updated(PaymentMethod $paymentMethod): void
    {
        $this->clearCache($paymentMethod);
    }

    public function deleted(PaymentMethod $paymentMethod): void
    {
        $this->clearCache($paymentMethod);
    }

    public function restored(PaymentMethod $paymentMethod): void
    {
        $this->clearCache($paymentMethod);
    }

    public function forceDeleted(PaymentMethod $paymentMethod): void
    {
        $this->clearCache($paymentMethod);
    }

    protected function clearCache(PaymentMethod $paymentMethod): void
    {
        if ($paymentMethod->cooperative_id) {
            $this->cacheService->clearCooperativeCache($paymentMethod->cooperative_id);
        }
    }

    /** Cakupan hanya berarti untuk metode saldo simpanan; jenis lain tidak menyimpannya. */
    protected function normalizeSavingBalanceScope(PaymentMethod $paymentMethod): void
    {
        if (! $paymentMethod->isSavingBalance()) {
            $paymentMethod->saving_balance_scope = null;
        }
    }

    protected function normalizeAutomaticMethod(PaymentMethod $paymentMethod): void
    {
        if ($paymentMethod->payment_mode === PaymentMode::Automatic) {
            $paymentMethod->requires_proof = false;
        }
    }
}
