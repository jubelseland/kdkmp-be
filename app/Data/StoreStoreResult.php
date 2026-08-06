<?php

namespace App\Data;

use App\Models\Store;

readonly class StoreStoreResult
{
    public function __construct(
        public Store $store,
        public bool $restored,
    ) {}
}
