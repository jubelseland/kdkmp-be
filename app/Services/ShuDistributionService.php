<?php

namespace App\Services;

use App\Enums\ShuCapitalBalanceMethod;
use App\Enums\ShuResignedMemberPolicy;
use App\Models\LoanPayment;
use App\Models\Member;
use App\Models\Order;
use App\Models\PosTransaction;
use App\Models\SavingType;
use App\Models\ShuAllocationSetting;
use App\Models\ShuDistribution;
use App\Models\ShuMigrationContribution;
use App\Models\ShuPeriod;
use App\Support\ShuAllocationCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service untuk membagi SHU ke anggota berdasarkan Jasa Modal dan Jasa Usaha
 */
class ShuDistributionService
{
    /**
     * Hitung pembagian SHU tanpa menyimpan apa pun.
     *
     * @return array{
     *     members: array<int, array{jasa_modal: float, jasa_usaha: float}>,
     *     total_jasa_modal: float,
     *     total_jasa_usaha: float,
     *     rules: array<string, mixed>
     * }
     *
     * @throws \Exception
     */
    public function preview(ShuPeriod $period): array
    {
        if (! $period->canBeDistributed()) {
            throw new \Exception("Periode SHU tidak dapat dibagikan. Status: {$period->status}");
        }

        if ((float) $period->shu_amount <= 0) {
            throw new \Exception('SHU periode ini nol atau negatif (rugi, atau habis menutup rugi tahun sebelumnya), sehingga tidak dapat dibagikan kepada anggota.');
        }

        // Ambil pengaturan alokasi aktif
        $allocationSetting = ShuAllocationSetting::where('cooperative_id', $period->cooperative_id)
            ->where('is_active', true)
            ->first();

        if (! $allocationSetting) {
            throw new \Exception('Pengaturan alokasi SHU belum dibuat untuk koperasi ini.');
        }

        // Validasi total persentase = 100%
        $totalPercentage = $allocationSetting->total_percentage;
        if (abs($totalPercentage - 100) > 0.01) {
            throw new \Exception("Total persentase alokasi harus tepat 100%. Saat ini: {$totalPercentage}%");
        }

        // Ambil item alokasi yang aktif
        $allocationItems = $allocationSetting->items()
            ->where('is_active', true)
            ->with('allocationType')
            ->orderBy('order')
            ->get();

        // Cari item Jasa Modal dan Jasa Usaha
        $jasaModalItem = $allocationItems->firstWhere('allocationType.code', 'jasa_modal');
        $jasaUsahaItem = $allocationItems->firstWhere('allocationType.code', 'jasa_usaha');

        if (! $jasaModalItem || ! $jasaUsahaItem) {
            throw new \Exception('Item alokasi Jasa Modal atau Jasa Usaha tidak ditemukan.');
        }

        // Hitung jumlah alokasi
        $jasaModalAmount = ShuAllocationCalculator::percentageOf(
            (float) $period->shu_amount,
            (float) $jasaModalItem->percentage,
        );
        $jasaUsahaAmount = ShuAllocationCalculator::percentageOf(
            (float) $period->shu_amount,
            (float) $jasaUsahaItem->percentage,
        );

        $method = $allocationSetting->capital_balance_method ?? ShuCapitalBalanceMethod::PeriodEnd;

        $resignedPolicy = $allocationSetting->resigned_member_policy ?? ShuResignedMemberPolicy::Include;
        $eligibleMemberIds = $this->eligibleMemberIds($period, $resignedPolicy);

        $members = [];

        foreach ($this->jasaModalShares($period, $method, $jasaModalAmount, $eligibleMemberIds) as $memberId => $amount) {
            $members[$memberId] = ['jasa_modal' => $amount, 'jasa_usaha' => 0.0];
        }

        $jasaUsaha = $this->jasaUsahaShares($period, $jasaUsahaAmount, $eligibleMemberIds);

        foreach ($jasaUsaha['shares'] as $memberId => $amount) {
            $members[$memberId] ??= ['jasa_modal' => 0.0, 'jasa_usaha' => 0.0];
            $members[$memberId]['jasa_usaha'] = $amount;
        }

        $savingTypes = SavingType::where('cooperative_id', $period->cooperative_id)
            ->orderBy('name')
            ->get(['name', 'counts_for_shu_capital']);

        return [
            'members' => $members,
            'total_jasa_modal' => $jasaModalAmount,
            'total_jasa_usaha' => $jasaUsahaAmount,
            'rules' => [
                'capital_balance_method' => $method->value,
                'resigned_member_policy' => $resignedPolicy->value,
                'counted_saving_types' => $savingTypes->where('counts_for_shu_capital', true)->pluck('name')->values()->all(),
                'excluded_saving_types' => $savingTypes->where('counts_for_shu_capital', false)->pluck('name')->values()->all(),
                'jasa_modal_percentage' => (float) $jasaModalItem->percentage,
                'jasa_usaha_percentage' => (float) $jasaUsahaItem->percentage,
                'jasa_usaha_units' => $jasaUsaha['units'],
                'non_member_reserve' => $jasaUsaha['non_member_reserve'],
                'shu_amount' => (float) $period->shu_amount,
            ],
        ];
    }

    /**
     * Bagikan SHU ke anggota berdasarkan alokasi yang sudah ditentukan
     *
     * @return array ['distributed' => int, 'total_jasa_modal' => float, 'total_jasa_usaha' => float]
     *
     * @throws \Exception
     */
    public function distributeShu(ShuPeriod $period, ?int $distributedBy = null): array
    {
        $calculation = $this->preview($period);

        return DB::transaction(function () use ($period, $calculation, $distributedBy) {
            // Hapus permanen distribusi lama agar unique (shu_period_id, member_id)
            // tidak bentrok saat recreate (soft-delete + firstOrNew = UCV).
            ShuDistribution::withTrashed()
                ->where('shu_period_id', $period->id)
                ->forceDelete();

            $modalCount = 0;
            $usahaCount = 0;

            foreach ($calculation['members'] as $memberId => $share) {
                ShuDistribution::create([
                    'cooperative_id' => $period->cooperative_id,
                    'shu_period_id' => $period->id,
                    'member_id' => $memberId,
                    'jasa_modal_amount' => $share['jasa_modal'],
                    'jasa_usaha_amount' => $share['jasa_usaha'],
                    'total_amount' => $share['jasa_modal'] + $share['jasa_usaha'],
                    'status' => 'pending',
                ]);

                $modalCount += $share['jasa_modal'] > 0 ? 1 : 0;
                $usahaCount += $share['jasa_usaha'] > 0 ? 1 : 0;
            }

            // Simpan aturan yang dipakai, agar tetap bisa dijelaskan walau pengaturan berubah.
            $period->update([
                'status' => 'distributed',
                'distribution_rules' => [
                    ...$calculation['rules'],
                    'distributed_at' => now()->toDateTimeString(),
                    'distributed_by' => $distributedBy,
                ],
            ]);

            Log::info("ShuDistributionService: SHU berhasil dibagikan untuk periode {$period->period_year}. Jasa Modal: {$calculation['total_jasa_modal']}, Jasa Usaha: {$calculation['total_jasa_usaha']}");

            return [
                'distributed' => $modalCount + $usahaCount,
                'total_jasa_modal' => $calculation['total_jasa_modal'],
                'total_jasa_usaha' => $calculation['total_jasa_usaha'],
                'jasa_modal_distributions' => $modalCount,
                'jasa_usaha_distributions' => $usahaCount,
            ];
        });
    }

    /**
     * Anggota yang berhak mendapat SHU periode ini, dipakai sama untuk Jasa Modal dan Jasa Usaha.
     * Anggota aktif selalu berhak. Anggota yang keluar berhak bila kebijakan koperasi mengizinkan
     * dan keluarnya pada atau setelah awal periode; yang keluar sebelumnya bukan anggota lagi saat itu.
     *
     * @return list<int>
     */
    protected function eligibleMemberIds(ShuPeriod $period, ShuResignedMemberPolicy $policy): array
    {
        return Member::query()
            ->where('cooperative_id', $period->cooperative_id)
            ->where(function ($query) use ($period, $policy): void {
                $query->where('membership_status', 'active');

                if ($policy === ShuResignedMemberPolicy::Include) {
                    $query->orWhere(fn ($resigned) => $resigned
                        ->where('membership_status', 'resigned')
                        ->whereDateFrom('resign_date', $period->period_start_date));
                }
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Bagian Jasa Modal tiap anggota yang berhak, proporsional terhadap simpanannya.
     *
     * @param  list<int>  $eligibleMemberIds
     * @return array<int, float>
     */
    protected function jasaModalShares(ShuPeriod $period, ShuCapitalBalanceMethod $method, float $totalAmount, array $eligibleMemberIds): array
    {
        $basis = app(ShuCapitalBalanceService::class)->basisByMember($period, $method);

        $memberSavings = collect(array_keys($basis))
            ->intersect($eligibleMemberIds)
            ->mapWithKeys(fn (int $id): array => [$id => $basis[$id]])
            ->all();

        return $this->proportionalShares($totalAmount, $memberSavings, 'Total simpanan = 0, tidak dapat membagikan Jasa Modal.');
    }

    /**
     * Dasar pembagian Jasa Usaha per anggota, dipisah per unit: perdagangan (pembelian Order + POS)
     * dan simpan pinjam (bunga pinjaman yang dibayar).
     *
     * @param  list<int>  $eligibleMemberIds
     * @return array{perdagangan: array<int, float>, simpan_pinjam: array<int, float>}
     */
    protected function jasaUsahaBases(ShuPeriod $period, array $eligibleMemberIds): array
    {
        // Ambil semua anggota aktif yang punya transaksi dalam periode
        $startDate = $period->period_start_date;
        $endDate = $period->period_end_date;

        // 1. Transaksi pembelian (Order + PosTransaction)
        $orderTransactions = Order::where('cooperative_id', $period->cooperative_id)
            ->whereNotNull('member_id')
            ->whereBetween('order_date', [$startDate, $endDate])
            ->whereIn('status', ['completed', 'delivered'])
            ->select('member_id', DB::raw('SUM(total_amount) as total'))
            ->groupBy('member_id')
            ->get()
            ->keyBy('member_id');

        $posTransactions = PosTransaction::where('cooperative_id', $period->cooperative_id)
            ->whereNotNull('member_id')
            ->whereBetween('transaction_date', [$startDate, $endDate])
            ->where('status', 'completed')
            ->select('member_id', DB::raw('SUM(total_amount) as total'))
            ->groupBy('member_id')
            ->get()
            ->keyBy('member_id');

        // 2. Jasa pinjaman: bunga yang benar-benar dibayar anggota dalam periode (pendapatan koperasi)
        $loanTransactions = LoanPayment::query()
            ->join('loans', 'loans.id', '=', 'loan_payments.loan_id')
            ->where('loan_payments.cooperative_id', $period->cooperative_id)
            ->whereNotNull('loans.member_id')
            ->where('loan_payments.status', 'confirmed')
            ->whereBetween('loan_payments.payment_date', [$startDate, $endDate])
            ->select('loans.member_id', DB::raw('SUM(loan_payments.interest_payment) as total'))
            ->groupBy('loans.member_id')
            ->get()
            ->keyBy('member_id');

        $eligible = collect($eligibleMemberIds);
        $trade = [];
        $loans = [];

        foreach ($orderTransactions->keys()->merge($posTransactions->keys())->unique()->intersect($eligible) as $memberId) {
            $trade[(int) $memberId] = (float) ($orderTransactions->get($memberId)?->total ?? 0) + (float) ($posTransactions->get($memberId)?->total ?? 0);
        }

        foreach ($loanTransactions->keys()->unique()->intersect($eligible) as $memberId) {
            $loans[(int) $memberId] = (float) $loanTransactions->get($memberId)->total;
        }

        // 3. Jasa usaha di luar aplikasi (pembukuan lama koperasi yang baru migrasi)
        $migrated = ShuMigrationContribution::query()
            ->where('cooperative_id', $period->cooperative_id)
            ->where('period_year', $period->period_year)
            ->whereIn('member_id', $eligibleMemberIds)
            ->get();

        foreach ($migrated as $row) {
            if ((float) $row->trade_amount > 0) {
                $trade[$row->member_id] = ($trade[$row->member_id] ?? 0.0) + (float) $row->trade_amount;
            }

            if ((float) $row->loan_interest_amount > 0) {
                $loans[$row->member_id] = ($loans[$row->member_id] ?? 0.0) + (float) $row->loan_interest_amount;
            }
        }

        return ['perdagangan' => $trade, 'simpan_pinjam' => $loans];
    }

    /**
     * Bagian Jasa Usaha tiap anggota yang berhak. Pot Jasa Usaha dibagi per unit usaha menurut laba kotor
     * unit tersebut dari transaksi anggota, lalu tiap pot dibagi menurut kontribusi anggota di unit itu.
     * Bagian laba dari non anggota dan pot unit yang tak punya penerima tidak dibagikan ke anggota.
     * Bila laporan belum punya laba per unit, dipakai dasar gabungan seperti sebelumnya.
     *
     * @param  list<int>  $eligibleMemberIds
     * @return array{shares: array<int, float>, units: array<string, float>, non_member_reserve: float}
     */
    protected function jasaUsahaShares(ShuPeriod $period, float $totalAmount, array $eligibleMemberIds): array
    {
        $bases = $this->jasaUsahaBases($period, $eligibleMemberIds);
        $weights = $this->businessUnitWeights($period);

        if ($weights === null) {
            $combined = [];

            foreach ($bases as $unitBasis) {
                foreach ($unitBasis as $memberId => $basis) {
                    $combined[$memberId] = ($combined[$memberId] ?? 0.0) + $basis;
                }
            }

            return [
                'shares' => $this->proportionalShares($totalAmount, $combined, 'Total transaksi = 0, tidak dapat membagikan Jasa Usaha.'),
                'units' => [],
                'non_member_reserve' => 0.0,
            ];
        }

        $shares = [];
        $units = [];

        foreach (['perdagangan', 'simpan_pinjam'] as $unit) {
            $units[$unit] = round($totalAmount * $weights[$unit], 2);

            foreach ($this->proportionalShares($units[$unit], $bases[$unit], "Dasar Jasa Usaha unit {$unit} = 0, pot unit tidak dibagikan.") as $memberId => $amount) {
                $shares[$memberId] = ($shares[$memberId] ?? 0.0) + $amount;
            }
        }

        return [
            'shares' => $shares,
            'units' => $units,
            'non_member_reserve' => round($totalAmount * $weights['non_member'], 2),
        ];
    }

    /**
     * Porsi tiap unit atas pot Jasa Usaha, dari laba kotor (pendapatan dikurangi HPP) unit pada periode SHU.
     * Laba kotor perdagangan dipecah menurut porsi pendapatan anggota dan non anggota. Null bila tak ada laba kotor.
     *
     * @return array{perdagangan: float, simpan_pinjam: float, non_member: float}|null
     */
    protected function businessUnitWeights(ShuPeriod $period): ?array
    {
        $income = app(FinancialReportService::class)->getIncomeStatement(
            $period->cooperative_id,
            $period->period_start_date,
            $period->period_end_date
        );

        $sum = fn (array $byUnit, array $units): float => collect($units)->sum(fn (string $unit): float => (float) collect($byUnit[$unit] ?? [])->sum('amount'));

        $tradeUnits = ['Gerai Sembako', 'Hasil Pertanian'];
        $tradeRevenue = $sum($income['revenues'] ?? [], $tradeUnits);
        $tradeProfit = max(0.0, $tradeRevenue - $sum($income['cogs'] ?? [], $tradeUnits));
        $loanProfit = max(0.0, $sum($income['revenues'] ?? [], ['Unit Simpan Pinjam']) - $sum($income['cogs'] ?? [], ['Unit Simpan Pinjam']));

        $nonMemberRatio = $tradeRevenue > 0
            ? min(1.0, (float) ($income['member_summary']['non_member'] ?? 0) / $tradeRevenue)
            : 0.0;

        $memberTrade = $tradeProfit * (1 - $nonMemberRatio);
        $nonMember = $tradeProfit * $nonMemberRatio;
        $total = $memberTrade + $loanProfit + $nonMember;

        if ($total <= 0) {
            return null;
        }

        return [
            'perdagangan' => $memberTrade / $total,
            'simpan_pinjam' => $loanProfit / $total,
            'non_member' => $nonMember / $total,
        ];
    }

    /**
     * @param  array<int, float|int|string>  $basisByMember
     * @return array<int, float>
     */
    protected function proportionalShares(float $totalAmount, array $basisByMember, string $emptyMessage): array
    {
        $totalBasis = (float) array_sum($basisByMember);

        if ($totalBasis <= 0) {
            Log::warning("ShuDistributionService: {$emptyMessage}");

            return [];
        }

        return array_map(
            fn ($basis): float => (float) ShuAllocationCalculator::proportionalAmount($totalAmount, (float) $basis, $totalBasis),
            $basisByMember,
        );
    }

    /**
     * Recalculate distribusi SHU untuk periode yang sudah ada
     *
     * @throws \Exception
     */
    public function recalculateDistribution(ShuPeriod $period, ?int $distributedBy = null): array
    {
        if ($period->status !== 'distributed') {
            throw new \Exception("Periode SHU belum dibagikan. Status: {$period->status}");
        }

        // Kembalikan ke calculated agar gate distributeShu lolos, lalu bagikan ulang.
        $period->update(['status' => 'calculated']);

        return $this->distributeShu($period, $distributedBy);
    }
}
