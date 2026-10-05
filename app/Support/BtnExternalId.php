<?php

namespace App\Support;

/**
 * X-EXTERNAL-ID BTN SNAP: maksimal 16 karakter alfanumerik dan unik per request dalam hari yang sama
 * (spesifikasi BTN OPEN API SNAP VA v2.04, A.3.2). Dipakai ulang di hari yang sama akan ditolak 409XX00.
 */
final class BtnExternalId
{
    public const MAX_LENGTH = 16;

    public const PREFIX_CREATE = 'C';

    public const PREFIX_UPDATE = 'U';

    public const PREFIX_INQUIRY = 'I';

    public const PREFIX_REPORT = 'R';

    private const ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public static function generate(string $prefix): string
    {
        if (! preg_match('/^[A-Z]$/', $prefix)) {
            throw new \InvalidArgumentException('Prefix X-EXTERNAL-ID harus satu huruf kapital.');
        }

        $randomPart = '';
        $alphabetLastIndex = strlen(self::ALPHABET) - 1;

        for ($i = 1; $i < self::MAX_LENGTH; $i++) {
            $randomPart .= self::ALPHABET[random_int(0, $alphabetLastIndex)];
        }

        return $prefix.$randomPart;
    }

    public static function isValid(string $externalId): bool
    {
        return preg_match('/^[A-Za-z0-9]{1,'.self::MAX_LENGTH.'}$/', $externalId) === 1;
    }
}
