<?php

namespace App\Services\Simkopdes;

use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntryDetail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class SimkopdesFinancialReportPayloadMapper
{
    public function __construct(
        private readonly SimkopdesFinancialTemplateProvider $templateProvider = new SimkopdesFinancialTemplateProvider,
    ) {}

    /**
     * PDF §7 — financial report (standar KDKMP), plaintext before encrypt.
     *
     * SAKEP & EMKM dikirim kosong; KDMP memakai standar KDKMP.
     *
     * @return array<string, mixed>|null
     */
    public function financialReport(Cooperative $cooperative, Carbon $start, Carbon $end): ?array
    {
        $nikop = trim((string) $cooperative->nik);
        if ($nikop === '') {
            return null;
        }

        $template = $this->templateProvider->forCooperative($cooperative);
        $posisiKeuangan = $this->buildSection($cooperative, $start, $end, (array) ($template['laporan_posisi_keuangan_kdkmp'] ?? []));
        $labaRugi = $this->buildSection($cooperative, $start, $end, (array) ($template['laporan_laba_rugi_kdkmp'] ?? []));

        return [
            'nikop' => $nikop,
            'periode_transaksi_mulai' => $start->toDateString(),
            'periode_transaksi_akhir' => $end->toDateString(),
            'laporan_keuangan_sakep' => [
                'laporan_posisi_keuangan_sakep' => [],
                'perhitungan_hasil_usaha_sakep' => [],
                'laporan_perubahan_ekuitas_sakep' => [],
                'laporan_arus_kas_sakep' => [],
            ],
            'laporan_keuangan_emkm' => [
                'laporan_posisi_keuangan_emkm' => [],
                'laporan_laba_rugi_emkm' => [],
            ],
            'laporan_keuangan_kdkmp' => [
                'laporan_posisi_keuangan_kdkmp' => $posisiKeuangan,
                'laporan_laba_rugi_kdkmp' => $labaRugi,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function buildSection(Cooperative $cooperative, Carbon $start, Carbon $end, array $rows): array
    {
        $codes = $this->collectKdmpCodes($rows);
        $balances = $this->loadBalances($cooperative, $start, $end, $codes);

        $result = [];

        foreach ($rows as $row) {
            $entry = [
                'account_code' => (string) $row['code'],
                'account_name' => (string) $row['name'],
            ];

            if (! empty($row['amount'])) {
                $entry['amount'] = $this->resolveAmount($row, $balances);
            }

            $result[] = $entry;
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{bs: list<string>, is: list<string>}
     */
    private function collectKdmpCodes(array $rows): array
    {
        $bs = [];
        $is = [];

        foreach ($rows as $row) {
            if (empty($row['amount'])) {
                continue;
            }

            $section = (string) ($row['section'] ?? 'bs');
            foreach ((array) ($row['map'] ?? []) as $code) {
                if ($section === 'is') {
                    $is[] = (string) $code;
                } else {
                    $bs[] = (string) $code;
                }
            }
        }

        return ['bs' => array_values(array_unique($bs)), 'is' => array_values(array_unique($is))];
    }

    /**
     * Saldo debit/kredit per kode COA KDMP.
     *
     * @param  array{bs: list<string>, is: list<string>}  $codes
     * @return array{bs: array<string, array{debit: float, credit: float}>, is: array<string, array{debit: float, credit: float}>}
     */
    private function loadBalances(Cooperative $cooperative, Carbon $start, Carbon $end, array $codes): array
    {
        return [
            'bs' => $this->queryBalances($cooperative, $codes['bs'], null, $end, false),
            'is' => $this->queryBalances($cooperative, $codes['is'], $start, $end, true),
        ];
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, array{debit: float, credit: float}>
     */
    private function queryBalances(Cooperative $cooperative, array $codes, ?Carbon $start, Carbon $end, bool $excludeClosing): array
    {
        if ($codes === []) {
            return [];
        }

        // Setiap akun id dipetakan ke kode anchor (kode di template). Sub-akun
        // kustom koperasi (mis. "Bank BCA" turunan dari "1102 Bank") ikut di-roll-up
        // ke kode induknya, sehingga saldonya tetap terhitung.
        $idToCode = $this->resolveAccountIdToAnchorCode($cooperative, $codes);

        if ($idToCode === []) {
            return [];
        }

        $rows = JournalEntryDetail::query()
            ->whereIn('chart_of_account_id', array_keys($idToCode))
            ->whereHas('journalEntry', function ($query) use ($cooperative, $start, $end, $excludeClosing): void {
                $query->where('cooperative_id', $cooperative->id)
                    ->where('status', 'posted')
                    ->where('journal_date', '<=', $end->toDateString());

                if ($start !== null) {
                    $query->where('journal_date', '>=', $start->toDateString());
                }

                if ($excludeClosing) {
                    $query->where('journal_type', '!=', 'closing');
                }
            })
            ->selectRaw('chart_of_account_id, SUM(debit_amount) as total_debit, SUM(credit_amount) as total_credit')
            ->groupBy('chart_of_account_id')
            ->get();

        $balances = [];
        foreach ($rows as $row) {
            $code = $idToCode[(int) $row->chart_of_account_id] ?? null;
            if ($code === null) {
                continue;
            }

            // Beberapa akun (induk + sub-akun) bisa memetakan ke kode anchor yang
            // sama, jadi akumulasikan, bukan timpa.
            $balances[$code]['debit'] = ($balances[$code]['debit'] ?? 0.0) + (float) $row->total_debit;
            $balances[$code]['credit'] = ($balances[$code]['credit'] ?? 0.0) + (float) $row->total_credit;
        }

        return $balances;
    }

    /**
     * Petakan setiap akun id (anchor + seluruh turunannya) ke kode anchor.
     *
     * @param  list<string>  $codes
     * @return array<int, string>
     */
    private function resolveAccountIdToAnchorCode(Cooperative $cooperative, array $codes): array
    {
        /** @var Collection<int, ChartOfAccount> $accounts */
        $accounts = ChartOfAccount::query()
            ->forCooperative($cooperative->id)
            ->get(['id', 'code', 'parent_id']);

        if ($accounts->isEmpty()) {
            return [];
        }

        $childrenByParent = [];
        foreach ($accounts as $account) {
            $parentId = $account->parent_id !== null ? (int) $account->parent_id : null;
            if ($parentId !== null) {
                $childrenByParent[$parentId][] = (int) $account->id;
            }
        }

        $idToCode = [];

        foreach ($accounts as $account) {
            if (! in_array((string) $account->code, $codes, true)) {
                continue;
            }

            $anchorCode = (string) $account->code;
            $anchorId = (int) $account->id;

            // Anchor + seluruh turunannya (BFS) → kode anchor.
            $stack = [$anchorId];
            while ($stack !== []) {
                $current = array_pop($stack);

                // Jangan timpa jika akun sudah menjadi anchor sendiri.
                if (! isset($idToCode[$current])) {
                    $idToCode[$current] = $anchorCode;
                }

                foreach ($childrenByParent[$current] ?? [] as $childId) {
                    $stack[] = $childId;
                }
            }
        }

        return $idToCode;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array{bs: array<string, array{debit: float, credit: float}>, is: array<string, array{debit: float, credit: float}>}  $balances
     */
    private function resolveAmount(array $row, array $balances): int
    {
        $section = (string) ($row['section'] ?? 'bs');
        $normal = (string) ($row['normal'] ?? 'debit');
        $pool = $section === 'is' ? $balances['is'] : $balances['bs'];

        $total = 0.0;

        foreach ((array) ($row['map'] ?? []) as $code) {
            $code = (string) $code;
            $debit = (float) ($pool[$code]['debit'] ?? 0);
            $credit = (float) ($pool[$code]['credit'] ?? 0);

            $total += $normal === 'debit'
                ? $debit - $credit
                : $credit - $debit;
        }

        return (int) round($total);
    }
}
