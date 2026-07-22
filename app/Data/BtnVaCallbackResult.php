<?php

declare(strict_types=1);

namespace App\Data;

readonly class BtnVaCallbackResult
{
    /**
     * @param  array<string, mixed>  $body
     */
    public function __construct(
        public int $httpStatus,
        public array $body,
    ) {}

    public function responseCode(): string
    {
        return (string) ($this->body['responseCode'] ?? '');
    }

    public function isSuccessful(): bool
    {
        return $this->httpStatus === 200 && $this->responseCode() === '2002500';
    }
}
