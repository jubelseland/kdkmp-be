<?php

namespace App\Data;

readonly class SavingAccountBackfillResult
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(
        public int $created,
        public int $skipped,
        public int $failed,
        public array $errors = [],
    ) {}

    public function totalProcessed(): int
    {
        return $this->created + $this->skipped + $this->failed;
    }
}
