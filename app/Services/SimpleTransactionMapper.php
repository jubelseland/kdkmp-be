<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use Illuminate\Support\Facades\Log;

class SimpleTransactionMapper
{
    /**
     * Convert simple transaction to journal entry details
     * 
     * @param array $data Simple transaction data
     * @return array Journal entry data with details
     */
    public static function convertToJournalEntry(array $data): array
    {
        $transactionType = $data['transaction_type'];
        $paymentMethod = $data['payment_method'];
        $category = $data['simple_category'];
        $amount = $data['simple_amount'];

        // Get payment account (Kas or Bank)
        $paymentAccountCode = $paymentMethod === 'bank' ? '1102' : '1101';
        $paymentAccount = ChartOfAccount::where('code', $paymentAccountCode)->first();

        if (!$paymentAccount) {
            throw new \Exception("Payment account not found: {$paymentAccountCode}");
        }

        // Get category account based on transaction type and category
        $categoryAccountCode = self::getCategoryAccountCode($transactionType, $category);
        $categoryAccount = ChartOfAccount::where('code', $categoryAccountCode)->first();

        if (!$categoryAccount) {
            throw new \Exception("Category account not found: {$categoryAccountCode}");
        }

        Log::info("SimpleTransactionMapper: Converting transaction", [
            'type' => $transactionType,
            'category' => $category,
            'payment_method' => $paymentMethod,
            'payment_account' => $paymentAccountCode,
            'category_account' => $categoryAccountCode,
        ]);

        // Build journal details based on transaction type
        $details = [];

        if ($transactionType === 'money_in') {
            // Money In: Debit Payment Account (Kas/Bank), Credit Category Account
            $details = [
                [
                    'chart_of_account_id' => $paymentAccount->id,
                    'debit_amount' => $amount,
                    'credit_amount' => 0,
                    'description' => self::getDebitDescription($category, $paymentMethod),
                    'order' => 0,
                ],
                [
                    'chart_of_account_id' => $categoryAccount->id,
                    'debit_amount' => 0,
                    'credit_amount' => $amount,
                    'description' => self::getCreditDescription($category),
                    'order' => 1,
                ],
            ];
        } elseif ($transactionType === 'money_out') {
            // Money Out: Debit Category Account, Credit Payment Account (Kas/Bank)
            $details = [
                [
                    'chart_of_account_id' => $categoryAccount->id,
                    'debit_amount' => $amount,
                    'credit_amount' => 0,
                    'description' => self::getDebitDescription($category, $paymentMethod),
                    'order' => 0,
                ],
                [
                    'chart_of_account_id' => $paymentAccount->id,
                    'debit_amount' => 0,
                    'credit_amount' => $amount,
                    'description' => self::getCreditDescription($category, $paymentMethod),
                    'order' => 1,
                ],
            ];
        }

        return [
            'journal_date' => $data['journal_date'],
            'journal_type' => 'general',
            'description' => $data['description'],
            'notes' => "Jurnal dari transaksi sederhana: " . self::getCategoryLabel($transactionType, $category),
            'details' => $details,
        ];
    }

    /**
     * Get account code based on category
     */
    private static function getCategoryAccountCode(string $transactionType, string $category): string
    {
        if ($transactionType === 'money_in') {
            return match ($category) {
                'consignment_income' => '4110', // Pendapatan Konsinyasi
                'rental_income' => '4201', // Pendapatan Sewa
                'interest_income' => '4202', // Pendapatan Bunga
                'investment_income' => '4203', // Pendapatan Hasil Investasi
                'other_comprehensive_income' => '4204', // Pendapatan Komprehensif Lainnya
                'other_income' => '4205', // Pendapatan Lainnya
                default => '4205',
            };
        }

        if ($transactionType === 'money_out') {
            return match ($category) {
                'salary' => '5204', // Beban Gaji dan Upah Karyawan
                'utilities' => '5205', // Beban Listrik, Air dan Telepon
                'maintenance' => '5206', // Beban Pemeliharaan dan Perbaikan
                'supplies' => '5207', // Beban Perlengkapan
                'rental_expense' => '5208', // Beban Sewa
                'admin_expense' => '5209', // Beban Administrasi dan Umum
                'tax_expense' => '5210', // Beban Pajak
                'promotion' => '5211', // Beban Promosi dan Pemasaran
                'transportation' => '5212', // Beban Transportasi
                'accommodation' => '5213', // Beban Akomodasi dan Konsumsi
                'insurance' => '5222', // Beban Asuransi
                'interest_expense' => '5203', // Beban Bunga
                'supervisor_expense' => '5301', // Beban Pengawas dan pengurus koperasi
                'training_expense' => '5302', // Beban Pembinaan
                'meeting_expense' => '5303', // Beban Rapat Anggota
                'operational_other' => '5223', // Beban Operasional Lainnya
                'supplier_payment' => '2115', // Utang Lainnya (bayar utang supplier)
                'other_expense' => '5401', // Beban Lainnya
                default => '5401',
            };
        }

        return '5401'; // Default: Beban Lainnya
    }

    /**
     * Get category label for notes
     */
    private static function getCategoryLabel(string $transactionType, string $category): string
    {
        if ($transactionType === 'money_in') {
            return match ($category) {
                'consignment_income' => 'Pendapatan Konsinyasi',
                'rental_income' => 'Pendapatan Sewa',
                'interest_income' => 'Pendapatan Bunga',
                'investment_income' => 'Pendapatan Hasil Investasi',
                'other_comprehensive_income' => 'Pendapatan Komprehensif Lainnya',
                'other_income' => 'Pendapatan Lainnya',
                default => 'Pendapatan Lainnya',
            };
        }

        if ($transactionType === 'money_out') {
            return match ($category) {
                'salary' => 'Gaji dan Upah Karyawan',
                'utilities' => 'Listrik, Air dan Telepon',
                'maintenance' => 'Pemeliharaan dan Perbaikan',
                'supplies' => 'Perlengkapan',
                'rental_expense' => 'Sewa',
                'admin_expense' => 'Administrasi dan Umum',
                'tax_expense' => 'Pajak',
                'promotion' => 'Promosi dan Pemasaran',
                'transportation' => 'Transportasi',
                'accommodation' => 'Akomodasi dan Konsumsi',
                'insurance' => 'Asuransi',
                'interest_expense' => 'Beban Bunga',
                'supervisor_expense' => 'Beban Pengawas dan Pengurus',
                'training_expense' => 'Beban Pembinaan',
                'meeting_expense' => 'Beban Rapat Anggota',
                'operational_other' => 'Beban Operasional Lainnya',
                'supplier_payment' => 'Bayar Utang Supplier',
                'other_expense' => 'Beban Lainnya',
                default => 'Beban Lainnya',
            };
        }

        return $category;
    }

    /**
     * Get debit description
     */
    private static function getDebitDescription(string $category, string $paymentMethod = null): string
    {
        if ($paymentMethod) {
            $method = $paymentMethod === 'bank' ? 'Bank' : 'Kas';
            return "Terima uang via {$method}";
        }

        return match ($category) {
            'salary' => 'Pembayaran gaji dan upah',
            'utilities' => 'Pembayaran listrik, air, telepon',
            'maintenance' => 'Biaya pemeliharaan dan perbaikan',
            'supplies' => 'Pembelian perlengkapan',
            'rental_expense' => 'Pembayaran sewa',
            'admin_expense' => 'Biaya administrasi dan umum',
            'tax_expense' => 'Pembayaran pajak',
            'promotion' => 'Biaya promosi dan pemasaran',
            'transportation' => 'Biaya transportasi',
            'accommodation' => 'Biaya akomodasi dan konsumsi',
            'insurance' => 'Pembayaran asuransi',
            'interest_expense' => 'Pembayaran beban bunga',
            'supervisor_expense' => 'Biaya pengawas dan pengurus',
            'training_expense' => 'Biaya pembinaan',
            'meeting_expense' => 'Biaya rapat anggota',
            'operational_other' => 'Beban operasional lainnya',
            'supplier_payment' => 'Pembayaran utang supplier',
            default => 'Pengeluaran',
        };
    }

    /**
     * Get credit description
     */
    private static function getCreditDescription(string $category, string $paymentMethod = null): string
    {
        if ($paymentMethod) {
            $method = $paymentMethod === 'bank' ? 'Bank' : 'Kas';
            return "Pembayaran via {$method}";
        }

        return match ($category) {
            'consignment_income' => 'Pendapatan konsinyasi',
            'rental_income' => 'Pendapatan sewa',
            'interest_income' => 'Pendapatan bunga',
            'investment_income' => 'Pendapatan hasil investasi',
            'other_comprehensive_income' => 'Pendapatan komprehensif lainnya',
            'other_income' => 'Pendapatan lainnya',
            default => 'Pendapatan',
        };
    }
}
