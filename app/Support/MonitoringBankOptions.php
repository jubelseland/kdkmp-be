<?php

namespace App\Support;

class MonitoringBankOptions
{
    public const OTHER = '__other__';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            'BRI' => 'BRI',
            'BNI' => 'BNI',
            'BTN' => 'BTN',
            'Mandiri' => 'Bank Mandiri',
            'BCA' => 'BCA',
            'BSI' => 'BSI',
            'CIMB Niaga' => 'CIMB Niaga',
            'Permata' => 'Bank Permata',
            'Danamon' => 'Bank Danamon',
            'Bank DKI' => 'Bank DKI',
            'Bank Jabar Banten' => 'Bank Jabar Banten (BJB)',
            self::OTHER => 'Lainnya',
        ];
    }

    /**
     * @return list<string>
     */
    public static function knownNames(): array
    {
        return array_values(array_filter(
            array_keys(self::options()),
            fn (string $key): bool => $key !== self::OTHER,
        ));
    }

    /**
     * Resolve nilai bank yang disimpan dari select + input "Lainnya".
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function resolveForSave(array $data): array
    {
        $selection = $data['bank_name'] ?? null;

        if ($selection === self::OTHER) {
            $custom = trim((string) ($data['bank_name_other'] ?? ''));
            $data['bank_name'] = $custom !== '' ? $custom : null;
        }

        unset($data['bank_name_other']);

        return $data;
    }

    /**
     * Siapkan state form: bank di luar daftar → pilih "Lainnya" + isi input custom.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function hydrateForForm(array $data): array
    {
        $bankName = $data['bank_name'] ?? null;

        if (blank($bankName)) {
            $data['bank_name_other'] = null;

            return $data;
        }

        if (! in_array($bankName, self::knownNames(), true)) {
            $data['bank_name_other'] = $bankName;
            $data['bank_name'] = self::OTHER;
        }

        return $data;
    }
}
