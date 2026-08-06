<?php

namespace App\Data;

use App\Models\ProgramType;

readonly class ProgramTypeStoreResult
{
    public function __construct(
        public ProgramType $programType,
        public bool $restored,
    ) {}
}
