<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\PaymentMethod;
use App\Repositories\Contracts\PaymentMethodRepositoryInterface;
use App\Services\CacheService;
use Illuminate\Database\Eloquent\Collection;

class PaymentMethodRepository implements PaymentMethodRepositoryInterface
{
    public function __construct(
        private readonly CacheService $cacheService,
    ) {}

    public function listActive(?int $cooperativeId = null): Collection
    {
        if ($cooperativeId) {
            /** @var Collection<int, PaymentMethod> $methods */
            $methods = $this->cacheService->getPaymentMethodsByCooperative($cooperativeId);

            return $methods;
        }

        return PaymentMethod::query()
            ->exceptInternalMethods()
            ->exceptDisabledGateway()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function findActiveById(int $id): ?PaymentMethod
    {
        return PaymentMethod::query()
            ->exceptInternalMethods()
            ->exceptDisabledGateway()
            ->where('is_active', true)
            ->find($id);
    }
}
