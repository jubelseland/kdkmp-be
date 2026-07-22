<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * @deprecated Gunakan {@see NumberGenerator} sebagai single source of truth.
 * Kelas ini hanya alias kompatibilitas mundur.
 */
class NumberGeneratorMultiTenant
{
    public static function generateSavingTransactionReference(int $cooperativeId): string
    {
        return NumberGenerator::generateSavingTransactionReferenceNumber($cooperativeId);
    }

    public static function generateWithdrawalBankReference(int $cooperativeId): string
    {
        return NumberGenerator::generateWithdrawalBankReference($cooperativeId);
    }

    public static function generateLoanNumber(int $cooperativeId): string
    {
        return NumberGenerator::generateLoanNumber($cooperativeId);
    }

    public static function generateLoanPaymentReference(int $cooperativeId): string
    {
        return NumberGenerator::generateLoanPaymentReference($cooperativeId);
    }

    public static function generateOrderNumber(int $cooperativeId): string
    {
        return NumberGenerator::generateOrderNumber($cooperativeId);
    }

    public static function generateTrackingNumber(int $cooperativeId): string
    {
        return NumberGenerator::generateTrackingNumber($cooperativeId);
    }

    public static function generateResignationNumber(int $cooperativeId): string
    {
        return NumberGenerator::generateResignationNumber($cooperativeId);
    }

    public static function generateCourierWithdrawalNumber(int $cooperativeId): string
    {
        return NumberGenerator::generateCourierWithdrawalNumber($cooperativeId);
    }

    public static function generateProgramTransactionReference(int $cooperativeId): string
    {
        return NumberGenerator::generateProgramTransactionReferenceNumber($cooperativeId);
    }
}
