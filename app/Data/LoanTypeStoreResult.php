<?php

namespace App\Data;

use App\Models\LoanType;

readonly class LoanTypeStoreResult
{
    public function __construct(
        public LoanType $loanType,
        public bool $restored,
    ) {}
}
