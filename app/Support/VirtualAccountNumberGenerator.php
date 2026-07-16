<?php

namespace App\Support;

use App\Models\Member;

final class VirtualAccountNumberGenerator
{
    public const STRATEGY_PRIMARY = 'primary';

    public const STRATEGY_DYNAMIC = 'dynamic';

    public const DYNAMIC_PREFIX = '8';

    /**
     * VA 17 digit: "9" + institution_code(4) + customerNo(12)
     * partnerServiceId di payload API = 5 digit numerik (sama seperti Paragon), tanpa pad spasi.
     *
     * @return array{
     *     partner_service_id: string,
     *     customer_no: string,
     *     virtual_account_no: string,
     *     va_strategy: string
     * }
     */
    public static function primaryForMember(Member $member, ?string $institutionCode = null): array
    {
        $customerNo = str_pad((string) $member->id, 12, '0', STR_PAD_LEFT);

        return self::build($customerNo, self::STRATEGY_PRIMARY, $institutionCode);
    }

    /**
     * @return array{
     *     partner_service_id: string,
     *     customer_no: string,
     *     virtual_account_no: string,
     *     va_strategy: string
     * }
     */
    public static function dynamicFromSequence(int $sequence, ?string $institutionCode = null): array
    {
        if ($sequence < 1 || $sequence > 99_999_999_999) {
            throw new \InvalidArgumentException('Sequence VA dinamis di luar rentang.');
        }

        $customerNo = self::DYNAMIC_PREFIX.str_pad((string) $sequence, 11, '0', STR_PAD_LEFT);

        return self::build($customerNo, self::STRATEGY_DYNAMIC, $institutionCode);
    }

    /**
     * @return array{
     *     partner_service_id: string,
     *     customer_no: string,
     *     virtual_account_no: string,
     *     va_strategy: string
     * }
     */
    public static function build(string $customerNo, string $strategy, ?string $institutionCode = null): array
    {
        if (! preg_match('/^\d{12}$/', $customerNo)) {
            throw new \InvalidArgumentException('customerNo harus 12 digit numerik.');
        }

        $code = $institutionCode ?? (string) config('services.btn.institution_code', '6436');
        $partnerServiceId = '9'.str_pad($code, 4, '0', STR_PAD_LEFT);
        $virtualAccountNo = $partnerServiceId.$customerNo;

        return [
            'partner_service_id' => $partnerServiceId,
            'customer_no' => $customerNo,
            'virtual_account_no' => $virtualAccountNo,
            'va_strategy' => $strategy,
        ];
    }

    /**
     * @deprecated Gunakan primaryForMember()
     *
     * @return array{
     *     partner_service_id: string,
     *     customer_no: string,
     *     virtual_account_no: string,
     *     va_strategy: string
     * }
     */
    public static function forMember(Member $member, ?string $institutionCode = null): array
    {
        return self::primaryForMember($member, $institutionCode);
    }
}
