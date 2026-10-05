<?php

namespace App\Support;

use App\Models\Member;
use Carbon\CarbonInterface;

final class VirtualAccountNumberGenerator
{
    public const STRATEGY_PRIMARY = 'primary';

    public const STRATEGY_DYNAMIC = 'dynamic';

    public const DYNAMIC_PREFIX = '8';

    /**
     * VA 17 digit: "9" + institution_code(4) + customerNo(12)
     * partnerServiceId di payload API = 5 digit numerik (sama seperti Paragon), tanpa pad spasi.
     *
     * customerNo = member_number 12 digit (lihat MemberNumberGenerator). Anggota tanpa member_number
     * yang valid tidak punya VA utama dan selalu memakai VA dinamis.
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
        if (! self::hasPrimary($member)) {
            throw new \InvalidArgumentException('Anggota belum memiliki nomor anggota 12 digit untuk VA utama.');
        }

        return self::build((string) $member->member_number, self::STRATEGY_PRIMARY, $institutionCode);
    }

    public static function hasPrimary(Member $member): bool
    {
        return MemberNumberGenerator::isValid($member->member_number);
    }

    /**
     * Kandidat VA dinamis: "8" + YYMMDD (WIB) + 5 digit acak 10000–99999, contoh 826100548217.
     * Keunikan dijamin oleh VirtualAccountAllocator melalui reservasi di btn_va_number_sequences.
     *
     * @return array{
     *     partner_service_id: string,
     *     customer_no: string,
     *     virtual_account_no: string,
     *     va_strategy: string
     * }
     */
    public static function dynamicCandidate(?CarbonInterface $date = null, ?string $institutionCode = null): array
    {
        $datePart = ($date ?? now())->copy()->setTimezone('Asia/Jakarta')->format('ymd');
        $randomPart = (string) random_int(10_000, 99_999);

        return self::build(self::DYNAMIC_PREFIX.$datePart.$randomPart, self::STRATEGY_DYNAMIC, $institutionCode);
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

        $code = $institutionCode ?? (string) config('services.btn.institution_code', '6663');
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
