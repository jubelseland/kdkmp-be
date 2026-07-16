<?php

namespace App\Services\PaymentGateway;

use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Support\VirtualAccountNumberGenerator;
use Illuminate\Support\Facades\DB;

class VirtualAccountAllocator
{
    /**
     * Allocate a VA for the member: primary if free, otherwise dynamic.
     * Must be called inside a DB transaction with the member locked.
     *
     * @return array{
     *     partner_service_id: string,
     *     customer_no: string,
     *     virtual_account_no: string,
     *     va_strategy: string
     * }
     */
    public function allocate(Member $member, ?string $institutionCode = null): array
    {
        $primaryPending = PaymentGatewaySession::query()
            ->forMember($member->id)
            ->pending()
            ->where('provider', 'btn')
            ->where('channel', 'virtual_account')
            ->where('va_strategy', VirtualAccountNumberGenerator::STRATEGY_PRIMARY)
            ->exists();

        if (! $primaryPending) {
            return VirtualAccountNumberGenerator::primaryForMember($member, $institutionCode);
        }

        $sequence = $this->nextDynamicSequence();

        return VirtualAccountNumberGenerator::dynamicFromSequence($sequence, $institutionCode);
    }

    private function nextDynamicSequence(): int
    {
        $id = DB::table('btn_va_number_sequences')->insertGetId([
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) $id;
    }
}
