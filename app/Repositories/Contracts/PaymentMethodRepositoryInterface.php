<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Collection;

interface PaymentMethodRepositoryInterface
{
    /**
     * @return Collection<int, PaymentMethod>
     */
    public function listActive(?int $cooperativeId = null): Collection;

    public function findActiveById(int $id): ?PaymentMethod;
}
