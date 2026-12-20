<?php

namespace App\Support;

use App\Services\MemberCreditJournalService;
use App\Services\SavingBalancePaymentService;
use App\Services\ShuPayoutService;

/**
 * Penanda teknis di deskripsi transaksi simpanan yang membuat jurnal otomatis melewati transaksinya. Penanda itu
 * hanya untuk server, jadi dibuang dari teks yang dikirim ke client.
 */
final class InternalMarkers
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            MemberCreditJournalService::SAVING_OFFSET_MARKER,
            ShuPayoutService::PAYOUT_MARKER,
            SavingBalancePaymentService::PAYMENT_MARKER,
        ];
    }

    public static function strip(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        return trim((string) preg_replace('/\s{2,}/', ' ', str_replace(self::all(), '', $text)));
    }
}
