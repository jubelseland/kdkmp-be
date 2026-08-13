<?php

namespace Database\Seeders;

use App\Models\SimkopdesFinancialAccount;
use App\Models\SimkopdesFinancialAccountMapping;
use Illuminate\Database\Seeder;

class SimkopdesFinancialAccountSeeder extends Seeder
{
    /**
     * Impor template KDKMP + pemetaan COA default dari
     * config/simkopdes_financial_kdkmp.php ke database. Idempotent: aman
     * dijalankan ulang, pemetaan default (global) disinkronkan ke config.
     */
    public function run(): void
    {
        $template = (array) config('simkopdes_financial_kdkmp', []);

        $sections = [
            'bs' => (array) ($template['laporan_posisi_keuangan_kdkmp'] ?? []),
            'is' => (array) ($template['laporan_laba_rugi_kdkmp'] ?? []),
        ];

        $sortOrder = 0;

        foreach ($sections as $section => $rows) {
            foreach ($rows as $row) {
                $sortOrder++;

                $account = SimkopdesFinancialAccount::updateOrCreate(
                    [
                        'section' => $section,
                        'account_code' => (string) $row['code'],
                    ],
                    [
                        'account_name' => (string) $row['name'],
                        'is_amount' => (bool) ($row['amount'] ?? false),
                        'normal' => $row['normal'] ?? null,
                        'sort_order' => $sortOrder,
                    ],
                );

                $this->syncGlobalMappings($account, (array) ($row['map'] ?? []));
            }
        }
    }

    /**
     * Sinkronkan pemetaan global (cooperative_id null) sesuai config.
     * Pemetaan khusus per koperasi yang dibuat lewat UI tidak disentuh.
     *
     * @param  list<string>  $codes
     */
    private function syncGlobalMappings(SimkopdesFinancialAccount $account, array $codes): void
    {
        $codes = array_values(array_unique(array_map('strval', $codes)));

        $account->mappings()
            ->whereNull('cooperative_id')
            ->whereNotIn('coa_code', $codes)
            ->delete();

        foreach ($codes as $code) {
            SimkopdesFinancialAccountMapping::firstOrCreate([
                'simkopdes_financial_account_id' => $account->id,
                'cooperative_id' => null,
                'coa_code' => $code,
            ]);
        }
    }
}
