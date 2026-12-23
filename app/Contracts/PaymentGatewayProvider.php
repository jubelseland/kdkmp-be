<?php

namespace App\Contracts;

use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

interface PaymentGatewayProvider
{
    public function provider(): string;

    public function channel(): string;

    /**
     * Create or update a payment instruction (e.g. VA) for the given payable.
     *
     * @return array{
     *     success: bool,
     *     external_order_id?: string,
     *     external_trx_id?: string,
     *     expired_at?: string|null,
     *     raw_response?: array<string, mixed>,
     *     request_payload?: array<string, mixed>,
     *     error?: string
     * }
     */
    public function initiate(
        PaymentMethod $paymentMethod,
        Member|User $member,
        Model $payable,
        string $amount,
        string $description,
        array $metadata = [],
    ): array;

    /**
     * Inquire payment status from the provider.
     *
     * @return array{success: bool, status?: string, data?: array<string, mixed>, error?: string}
     */
    public function inquire(PaymentGatewaySession $session): array;

    /**
     * Update an existing payment instruction without changing its VA or transaction identity.
     *
     * @return array<string, mixed>
     */
    public function update(
        PaymentGatewaySession $session,
        string $amount,
        ?CarbonInterface $expiresAt,
        string $externalId,
    ): array;
}
