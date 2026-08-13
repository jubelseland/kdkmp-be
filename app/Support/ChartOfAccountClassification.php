<?php

namespace App\Support;

use App\Models\ChartOfAccount;

/**
 * Aturan klasifikasi COA agar laporan keuangan (neraca, PHU, arus kas) tetap konsisten.
 */
class ChartOfAccountClassification
{
    /**
     * @return array<string, string>
     */
    public static function reportCategoriesFor(?string $accountType): array
    {
        return match ($accountType) {
            'asset' => [
                'Aset Lancar' => 'Aset Lancar',
                'Aset Tetap' => 'Aset Tetap',
                'Aset Tak Berwujud' => 'Aset Tak Berwujud',
            ],
            'liability' => [
                'Kewajiban Jk Pendek' => 'Kewajiban Jk Pendek',
                'Kewajiban Jk Panjang' => 'Kewajiban Jk Panjang',
            ],
            'equity' => [
                'Ekuitas' => 'Ekuitas',
            ],
            'revenue' => [
                'Pendapatan Operasional' => 'Pendapatan Operasional',
                'Pendapatan Non Operasional' => 'Pendapatan Non Operasional',
            ],
            'expense' => [
                'Harga Pokok Penjualan' => 'Harga Pokok Penjualan',
                'Beban Operasional' => 'Beban Operasional',
                'Beban Perkoperasian' => 'Beban Perkoperasian',
                'Beban Lain-lain' => 'Beban Lain-lain',
            ],
            default => self::allReportCategories(),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function allReportCategories(): array
    {
        return [
            'Aset Lancar' => 'Aset Lancar',
            'Aset Tetap' => 'Aset Tetap',
            'Aset Tak Berwujud' => 'Aset Tak Berwujud',
            'Kewajiban Jk Pendek' => 'Kewajiban Jk Pendek',
            'Kewajiban Jk Panjang' => 'Kewajiban Jk Panjang',
            'Ekuitas' => 'Ekuitas',
            'Pendapatan Operasional' => 'Pendapatan Operasional',
            'Pendapatan Non Operasional' => 'Pendapatan Non Operasional',
            'Harga Pokok Penjualan' => 'Harga Pokok Penjualan',
            'Beban Operasional' => 'Beban Operasional',
            'Beban Perkoperasian' => 'Beban Perkoperasian',
            'Beban Lain-lain' => 'Beban Lain-lain',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function cashFlowCategoryOptions(): array
    {
        return [
            'cash_equivalent' => 'Kas / Setara Kas (Kas, Bank, sub-rekening bank)',
            'operating' => 'Operasi (transaksi operasional)',
            'investing' => 'Investasi (transaksi investasi)',
            'financing' => 'Pendanaan (transaksi pendanaan)',
        ];
    }

    public static function isReportCategoryValidForType(?string $category, ?string $accountType): bool
    {
        if ($category === null || $accountType === null) {
            return false;
        }

        return array_key_exists($category, self::reportCategoriesFor($accountType));
    }

    /**
     * Akun yang harus diklasifikasi sebagai setara kas (Kas, Bank, rekening bank anak).
     */
    public static function mustUseCashEquivalent(?string $accountType, ?string $category, ?string $code, ?int $parentId): bool
    {
        if ($accountType !== 'asset' || $category !== 'Aset Lancar' || $code === null || $code === '') {
            return false;
        }

        if (self::isCashOrBankCode($code)) {
            return true;
        }

        if ($parentId === null) {
            return false;
        }

        $parent = ChartOfAccount::query()->find($parentId);

        if ($parent === null) {
            return false;
        }

        return $parent->cash_flow_category === 'cash_equivalent'
            || self::isCashOrBankCode((string) $parent->code);
    }

    public static function isCashOrBankCode(string $code): bool
    {
        return (bool) preg_match('/^110[12]\d*$/', $code);
    }

    public static function allowsCashEquivalent(?string $accountType, ?string $category): bool
    {
        return $accountType === 'asset' && $category === 'Aset Lancar';
    }

    /**
     * @return array{valid: bool, message: ?string}
     */
    public static function validateCashFlowCategory(
        ?string $cashFlowCategory,
        ?string $accountType,
        ?string $category,
        ?string $code,
        ?int $parentId,
    ): array {
        if ($cashFlowCategory === null || $cashFlowCategory === '') {
            return [
                'valid' => false,
                'message' => 'Kategori arus kas wajib diisi agar laporan arus kas akurat.',
            ];
        }

        if ($cashFlowCategory === 'cash_equivalent' && ! self::allowsCashEquivalent($accountType, $category)) {
            return [
                'valid' => false,
                'message' => 'Kategori "Kas / Setara Kas" hanya untuk akun Aset Lancar (Kas, Bank, sub-rekening).',
            ];
        }

        if (self::mustUseCashEquivalent($accountType, $category, $code, $parentId)
            && $cashFlowCategory !== 'cash_equivalent') {
            return [
                'valid' => false,
                'message' => 'Akun Kas/Bank (atau sub-rekening bank) wajib memakai kategori arus kas "Kas / Setara Kas".',
            ];
        }

        if (in_array($cashFlowCategory, ['operating', 'investing', 'financing'], true)) {
            return ['valid' => true, 'message' => null];
        }

        if ($cashFlowCategory === 'cash_equivalent') {
            return ['valid' => true, 'message' => null];
        }

        return [
            'valid' => false,
            'message' => 'Kategori arus kas tidak valid.',
        ];
    }

    /**
     * Saran klasifikasi saat memilih akun induk (mis. sub-rekening di bawah Bank).
     *
     * @return array{category: ?string, cash_flow_category: ?string}
     */
    public static function suggestFromParent(?int $parentId): array
    {
        if ($parentId === null) {
            return ['category' => null, 'cash_flow_category' => null];
        }

        $parent = ChartOfAccount::query()->find($parentId);

        if ($parent === null) {
            return ['category' => null, 'cash_flow_category' => null];
        }

        $suggestion = [
            'category' => $parent->category,
            'cash_flow_category' => $parent->cash_flow_category,
        ];

        if ($parent->cash_flow_category === 'cash_equivalent' || self::isCashOrBankCode((string) $parent->code)) {
            $suggestion['category'] = 'Aset Lancar';
            $suggestion['cash_flow_category'] = 'cash_equivalent';
        }

        return $suggestion;
    }
}
