<?php

declare(strict_types=1);

namespace App\Data;

readonly class SavingObligationBulkGenerateResult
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

    public function summaryMessage(): string
    {
        $message = "Berhasil generate {$this->created} tagihan";

        if ($this->skipped > 0) {
            $message .= ", {$this->skipped} tagihan dilewati (sudah ada)";
        }

        return $message;
    }
}
