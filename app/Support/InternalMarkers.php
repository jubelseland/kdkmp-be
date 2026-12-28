<?php

namespace App\Support;

use App\Services\Consignment\ConsignmentJournalService;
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
            ConsignmentJournalService::PAYOUT_MARKER,
        ];
    }

    /**
     * Potongan atau setoran simpanan yang menjadi pasangan pelunasan kredit anggota, pembayaran belanja, atau
     * pembayaran penitip. Hanya boleh dibalik dari pasangannya, agar saldo dan tagihannya berubah bersama.
     */
    public static function isPaymentCounterpart(?string $description): bool
    {
        return str_contains((string) $description, MemberCreditJournalService::SAVING_OFFSET_MARKER)
            || str_contains((string) $description, SavingBalancePaymentService::PAYMENT_MARKER)
            || str_contains((string) $description, ConsignmentJournalService::PAYOUT_MARKER);
    }

    public static function strip(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        return trim((string) preg_replace('/\s{2,}/', ' ', str_replace(self::all(), '', $text)));
    }
}
