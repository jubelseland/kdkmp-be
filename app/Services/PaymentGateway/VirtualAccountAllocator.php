<?php

namespace App\Services\PaymentGateway;

use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\User;
use App\Support\VirtualAccountNumberGenerator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class VirtualAccountAllocator
{
    private const MAX_DYNAMIC_ATTEMPTS = 10;

    /**
     * Allocate a VA for the member: primary if the member has one and it is free, otherwise dynamic.
     * Must be called inside a DB transaction with the payer locked.
     *
     * @return array{
     *     partner_service_id: string,
     *     customer_no: string,
     *     virtual_account_no: string,
     *     va_strategy: string
     * }
     */
    public function allocate(Member|User $member, ?string $institutionCode = null): array
    {
        // Pelanggan umum tidak punya nomor anggota, jadi selalu memakai VA sekali pakai.
        if ($member instanceof Member && VirtualAccountNumberGenerator::hasPrimary($member) && ! $this->isPrimaryOccupied($member)) {
            return VirtualAccountNumberGenerator::primaryForMember($member, $institutionCode);
        }

        return $this->reserveDynamic($institutionCode);
    }

    private function isPrimaryOccupied(Member $member): bool
    {
        return PaymentGatewaySession::query()
            ->forMember($member->id)
            ->occupyingVirtualAccount()
            ->where('provider', 'btn')
            ->where('channel', 'virtual_account')
            ->where('va_strategy', VirtualAccountNumberGenerator::STRATEGY_PRIMARY)
            ->exists();
    }

    /**
     * Reserve a never-used dynamic customerNo; the unique index on btn_va_number_sequences.customer_no
     * guarantees uniqueness even across concurrent requests.
     *
     * @return array{
     *     partner_service_id: string,
     *     customer_no: string,
     *     virtual_account_no: string,
     *     va_strategy: string
     * }
     */
    private function reserveDynamic(?string $institutionCode): array
    {
        for ($attempt = 1; $attempt <= self::MAX_DYNAMIC_ATTEMPTS; $attempt++) {
            $candidate = VirtualAccountNumberGenerator::dynamicCandidate(institutionCode: $institutionCode);

            try {
                DB::transaction(fn () => DB::table('btn_va_number_sequences')->insert([
                    'customer_no' => $candidate['customer_no'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));

                return $candidate;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw new RuntimeException('Gagal mengalokasikan nomor Virtual Account dinamis. Silakan coba lagi.');
    }
}
