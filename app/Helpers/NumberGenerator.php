<?php

namespace App\Helpers;

use App\Models\Cooperative;
use App\Models\Inventory;
use App\Models\Member;
use App\Models\PosTransaction;
use App\Models\ProgramAccount;
use App\Models\ProgramPackage;
use App\Models\SavingAccount;
use App\Models\SavingType;

class NumberGenerator
{
    public static function generateTransactionNumber(int $storeId): string
    {
        $date = date('Ymd');
        $storeCode = str_pad((string) $storeId, 2, '0', STR_PAD_LEFT);
        $prefix = "TRX-ST{$storeCode}-{$date}-";

        // Get last transaction for today in this store
        $lastTransaction = PosTransaction::where('store_id', $storeId)
            ->where('transaction_number', 'LIKE', $prefix.'%')
            ->orderBy('transaction_number', 'desc')
            ->lockForUpdate()
            ->first();

        if ($lastTransaction && preg_match('/-(\d+)$/', $lastTransaction->transaction_number, $matches)) {
            $sequence = intval($matches[1]) + 1;
        } else {
            $sequence = 1;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public static function generateInventoryNumber(string $type, int $cooperativeId): string
    {
        $date = date('Ymd');
        $typeCode = strtoupper($type);
        $coopCode = str_pad((string) $cooperativeId, 3, '0', STR_PAD_LEFT);
        $prefix = "INV-{$coopCode}-{$typeCode}-{$date}-";

        $lastInventory = Inventory::where('cooperative_id', $cooperativeId)
            ->where('reference_number', 'LIKE', $prefix.'%')
            ->orderBy('reference_number', 'desc')
            ->lockForUpdate()
            ->first();

        if ($lastInventory && preg_match('/-(\d+)$/', $lastInventory->reference_number, $matches)) {
            $sequence = intval($matches[1]) + 1;
        } else {
            $sequence = 1;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public static function generateMemberNumber(int $cooperativeId, ?string $nik = null): string
    {
        $normalizedNik = preg_replace('/\D+/', '', (string) $nik);
        if (! blank($normalizedNik)) {
            return $normalizedNik;
        }

        // Get village code from cooperative
        $cooperative = Cooperative::with('village')->find($cooperativeId);

        if (! $cooperative) {
            throw new \InvalidArgumentException("Cooperative dengan ID {$cooperativeId} tidak ditemukan");
        }

        if (! $cooperative->village) {
            $prefix = 'U'.str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT);

            $lastMember = Member::where('cooperative_id', $cooperativeId)
                ->where('member_number', 'LIKE', $prefix.'%')
                ->whereNotNull('member_number')
                ->orderBy('member_number', 'desc')
                ->lockForUpdate()
                ->first();

            if ($lastMember && preg_match('/^'.preg_quote($prefix, '/').'(\d{4})$/', $lastMember->member_number, $matches)) {
                $sequence = intval($matches[1]) + 1;
            } else {
                $sequence = 1;
            }

            if ($sequence > 9999) {
                throw new \OverflowException("Maximum member number reached for cooperative prefix {$prefix}");
            }

            return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
        }

        $villageCode = $cooperative->village->code;

        if (empty($villageCode)) {
            throw new \InvalidArgumentException("Village untuk cooperative {$cooperativeId} tidak memiliki code");
        }

        // Format: village_code + 4 digit sequence
        // Get last member for this village
        $lastMember = Member::whereHas('cooperative', function ($query) use ($villageCode) {
            $query->whereHas('village', function ($q) use ($villageCode) {
                $q->where('code', $villageCode);
            });
        })
            ->where('member_number', 'LIKE', $villageCode.'%')
            ->whereNotNull('member_number')
            ->orderBy('member_number', 'desc')
            ->lockForUpdate()
            ->first();

        if ($lastMember && preg_match('/^'.preg_quote($villageCode, '/').'(\d{4})$/', $lastMember->member_number, $matches)) {
            $sequence = intval($matches[1]) + 1;
        } else {
            $sequence = 1;
        }

        // Validate maximum sequence (9999 per village)
        if ($sequence > 9999) {
            throw new \OverflowException("Maximum member number reached for village dengan code {$villageCode}");
        }

        $sequencePart = str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);

        return $villageCode.$sequencePart; // 36031020010001, 36031020010002, etc.
    }

    public static function generateTrackingNumber(int $cooperativeId): string
    {
        return NumberGeneratorMultiTenant::generateTrackingNumber($cooperativeId);
    }

    /**
     * Generate account number for program tabungan
     * Format: {PROGRAM_TYPE}-{YEAR}-{NUMBER}
     * Contoh: UMRAH-2025-001
     */
    public static function generateProgramAccountNumber(int $programPackageId): string
    {
        $package = ProgramPackage::with('programType')->find($programPackageId);

        if (! $package) {
            throw new \InvalidArgumentException("Program package dengan ID {$programPackageId} tidak ditemukan");
        }

        if (! $package->programType) {
            throw new \InvalidArgumentException("Program package dengan ID {$programPackageId} tidak memiliki program type");
        }

        $programTypeCode = strtoupper($package->programType->code);
        $currentYear = date('Y');

        $lastAccount = ProgramAccount::where('account_number', 'like', "{$programTypeCode}-{$currentYear}-%")
            ->orderBy('account_number', 'desc')
            ->lockForUpdate()
            ->first();

        if ($lastAccount) {
            $lastNumber = (int) substr($lastAccount->account_number, -3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        $sequenceNumber = str_pad($nextNumber, 3, '0', STR_PAD_LEFT);

        return "{$programTypeCode}-{$currentYear}-{$sequenceNumber}";
    }

    /**
     * Generate reference number for program transaction
     * Format: PTRX-{YYYYMMDD}-{SEQUENCE}
     * Unique per cooperative
     */
    public static function generateProgramTransactionReferenceNumber(int $cooperativeId): string
    {
        return NumberGeneratorMultiTenant::generateProgramTransactionReference($cooperativeId);
    }

    /**
     * Generate unique resignation number
     * Format: RES-{YYYYMMDD}-{SEQUENCE}
     * Unique per cooperative
     */
    public static function generateResignationNumber(?int $cooperativeId = null): string
    {
        if (! $cooperativeId) {
            throw new \InvalidArgumentException('cooperative_id is required for resignation number generation');
        }

        return NumberGeneratorMultiTenant::generateResignationNumber($cooperativeId);
    }

    /**
     * Generate nomor rekening simpanan.
     * Format: [TAHUN][JENIS][URUT] — contoh: 2025001001
     */
    public static function generateSavingAccountNumber(SavingType $savingType): string
    {
        $currentYear = date('Y');

        $typeCode = match (strtolower($savingType->name)) {
            'simpanan pokok' => '001',
            'simpanan wajib' => '002',
            'simpanan sukarela' => '003',
            'simpanan berjangka' => '004',
            'simpanan hari tua' => '005',
            default => '999',
        };

        $lastAccount = SavingAccount::query()
            ->where('account_number', 'like', $currentYear.$typeCode.'%')
            ->orderByDesc('account_number')
            ->first();

        if ($lastAccount) {
            $nextNumber = (int) substr($lastAccount->account_number, -3) + 1;
        } else {
            $nextNumber = 1;
        }

        return $currentYear.$typeCode.str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
    }
}
