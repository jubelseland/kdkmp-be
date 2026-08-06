<?php

namespace App\Data;

use App\Models\ShuPeriod;

readonly class ShuPeriodStoreResult
{
    public function __construct(
        public ShuPeriod $shuPeriod,
        public bool $restored,
    ) {}
}
