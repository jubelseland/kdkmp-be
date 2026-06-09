<?php

namespace App\Services\Simkopdes;

use App\Models\Cooperative;
use App\Models\SimkopdesFinancialAccount;
use App\Models\SimkopdesFinancialAccountMapping;
use Illuminate\Support\Collection;

/**
 * Sumber template laporan keuangan KDKMP + pemetaan COA KDMP.
 *
 * Prioritas: data di database (dikelola superadmin lewat UI). Bila tabel
 * masih kosong (mis. belum di-seed / lingkungan test), jatuh balik ke
 * config/simkopdes_financial_kdkmp.php agar perilaku tetap sama.
 */
final class SimkopdesFinancialTemplateProvider
{
    /**
     * @return array{laporan_posisi_keuangan_kdkmp: list<array<string, mixed>>, laporan_laba_rugi_kdkmp: list<array<string, mixed>>}
     */
    public function forCooperative(Cooperative $cooperative): array
    {
        /** @var Collection<int, SimkopdesFinancialAccount> $accounts */
        $accounts = SimkopdesFinancialAccount::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($accounts->isEmpty()) {
            return $this->fromConfig();
        }

        $mapsByAccount = $this->loadMappings($accounts->pluck('id')->all(), $cooperative);

        $bs = [];
        $is = [];

        foreach ($accounts as $account) {
            $row = [
                'code' => (string) $account->account_code,
                'name' => (string) $account->account_name,
                'section' => (string) $account->section,
                'amount' => (bool) $account->is_amount,
            ];

            if ($account->is_amount) {
                $row['normal'] = (string) ($account->normal ?? 'debit');
                $row['map'] = $mapsByAccount[$account->id] ?? [];
            }

            if ($account->section === 'is') {
                $is[] = $row;
            } else {
                $bs[] = $row;
            }
        }

        return [
            'laporan_posisi_keuangan_kdkmp' => $bs,
            'laporan_laba_rugi_kdkmp' => $is,
        ];
    }

    /**
     * Daftar kode COA per akun: override per-koperasi bila ada, jika tidak
     * pakai pemetaan global (cooperative_id null).
     *
     * @param  list<int>  $accountIds
     * @return array<int, list<string>>
     */
    private function loadMappings(array $accountIds, Cooperative $cooperative): array
    {
        if ($accountIds === []) {
            return [];
        }

        /** @var Collection<int, SimkopdesFinancialAccountMapping> $mappings */
        $mappings = SimkopdesFinancialAccountMapping::query()
            ->whereIn('simkopdes_financial_account_id', $accountIds)
            ->where(function ($query) use ($cooperative): void {
                $query->whereNull('cooperative_id')
                    ->orWhere('cooperative_id', $cooperative->id);
            })
            ->get(['simkopdes_financial_account_id', 'cooperative_id', 'coa_code']);

        $global = [];
        $perCoop = [];

        foreach ($mappings as $mapping) {
            $accountId = (int) $mapping->simkopdes_financial_account_id;
            $code = (string) $mapping->coa_code;

            if ($mapping->cooperative_id === null) {
                $global[$accountId][] = $code;
            } else {
                $perCoop[$accountId][] = $code;
            }
        }

        $result = [];
        foreach ($accountIds as $accountId) {
            $codes = $perCoop[$accountId] ?? $global[$accountId] ?? [];
            $result[$accountId] = array_values(array_unique($codes));
        }

        return $result;
    }

    /**
     * @return array{laporan_posisi_keuangan_kdkmp: list<array<string, mixed>>, laporan_laba_rugi_kdkmp: list<array<string, mixed>>}
     */
    private function fromConfig(): array
    {
        $template = (array) config('simkopdes_financial_kdkmp', []);

        return [
            'laporan_posisi_keuangan_kdkmp' => (array) ($template['laporan_posisi_keuangan_kdkmp'] ?? []),
            'laporan_laba_rugi_kdkmp' => (array) ($template['laporan_laba_rugi_kdkmp'] ?? []),
        ];
    }
}
