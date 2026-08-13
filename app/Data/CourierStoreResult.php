<?php

namespace App\Data;

use App\Models\Courier;

readonly class CourierStoreResult
{
    public function __construct(
        public Courier $courier,
        public bool $restored,
        public ?string $plainPassword = null,
    ) {}
}
