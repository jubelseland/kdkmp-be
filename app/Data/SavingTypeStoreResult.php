<?php

namespace App\Data;

use App\Models\SavingType;

readonly class SavingTypeStoreResult
{
    public function __construct(
        public SavingType $savingType,
        public bool $restored,
    ) {}
}
