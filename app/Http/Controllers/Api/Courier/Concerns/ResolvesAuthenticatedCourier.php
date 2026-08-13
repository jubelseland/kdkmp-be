<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Courier\Concerns;

use App\Exceptions\CourierOperationException;
use App\Models\Courier;
use App\Repositories\Contracts\CourierRepositoryInterface;
use Illuminate\Support\Facades\Auth;

trait ResolvesAuthenticatedCourier
{
    protected function requireCourier(): Courier
    {
        /** @var CourierRepositoryInterface $repository */
        $repository = $this->courierRepository;

        $user = Auth::user();
        $courier = $repository->findByUserId((int) $user->id);

        if (! $courier) {
            throw CourierOperationException::courierNotFound();
        }

        return $courier;
    }
}
