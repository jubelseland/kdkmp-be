<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\Member;
use App\Models\Order;
use App\Models\PosTransaction;
use App\Models\SavingAccount;
use App\Models\ShuAllocationSetting;
use App\Models\ShuDistribution;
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
     * Bagikan SHU ke anggota berdasarkan alokasi yang sudah ditentukan
     *
     * @return array ['distributed' => int, 'total_jasa_modal' => float, 'total_jasa_usaha' => float]
     *
     * @throws \Exception
     */
    public function distributeShu(ShuPeriod $period, ?int $distributedBy = null): array
    {
        if (! $period->canBeDistributed()) {
            throw new \Exception("Periode SHU tidak dapat dibagikan. Status: {$period->status}");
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

        return DB::transaction(function () use (
            $period,
            $jasaModalAmount,
            $jasaUsahaAmount

        ) {
            // Hapus permanen distribusi lama agar unique (shu_period_id, member_id)
            // tidak bentrok saat recreate (soft-delete + firstOrNew = UCV).
            ShuDistribution::withTrashed()
                ->where('shu_period_id', $period->id)
                ->forceDelete();

            // 1. Bagikan Jasa Modal berdasarkan simpanan
            $jasaModalResult = $this->distributeJasaModal(
                $period,
                $jasaModalAmount
            );

            // 2. Bagikan Jasa Usaha berdasarkan transaksi
            $jasaUsahaResult = $this->distributeJasaUsaha(
                $period,
                $jasaUsahaAmount
            );

            // Update status periode
            $period->update([
                'status' => 'distributed',
            ]);

            Log::info("ShuDistributionService: SHU berhasil dibagikan untuk periode {$period->period_year}. Jasa Modal: {$jasaModalAmount}, Jasa Usaha: {$jasaUsahaAmount}");

            return [
                'distributed' => $jasaModalResult['count'] + $jasaUsahaResult['count'],
                'total_jasa_modal' => $jasaModalAmount,
                'total_jasa_usaha' => $jasaUsahaAmount,
                'jasa_modal_distributions' => $jasaModalResult['count'],
                'jasa_usaha_distributions' => $jasaUsahaResult['count'],
            ];
        });
    }

    /**
     * Bagikan Jasa Modal berdasarkan simpanan anggota
     *
     * @return array ['count' => int, 'total_distributed' => float]
     */
    protected function distributeJasaModal(ShuPeriod $period, float $totalAmount): array
    {
        // Ambil semua anggota aktif dengan simpanan
        // Jasa Modal berdasarkan simpanan sukarela (SavingAccount dengan balance > 0)
        $members = Member::where('cooperative_id', $period->cooperative_id)
            ->where('membership_status', 'active')
            ->whereHas('savingAccounts', function ($query) {
                $query->where('balance', '>', 0);
            })
            ->with(['savingAccounts' => function ($query) {
                $query->where('balance', '>', 0);
            }])
            ->get();

        if ($members->isEmpty()) {
            Log::warning('ShuDistributionService: Tidak ada anggota dengan simpanan untuk Jasa Modal.');

            return ['count' => 0, 'total_distributed' => 0];
        }

        // Hitung total simpanan semua anggota
        $totalSavings = 0;
        $memberSavings = [];

        foreach ($members as $member) {
            // Total simpanan anggota = sum dari semua saving accounts
            $memberTotalSavings = $member->savingAccounts->sum('balance');
            if ($memberTotalSavings > 0) {
                $memberSavings[$member->id] = $memberTotalSavings;
                $totalSavings += $memberTotalSavings;
            }
        }

        if ($totalSavings <= 0) {
            Log::warning('ShuDistributionService: Total simpanan = 0, tidak dapat membagikan Jasa Modal.');

            return ['count' => 0, 'total_distributed' => 0];
        }

        // Bagikan Jasa Modal proporsional
        $distributed = 0;
        $totalDistributed = 0;

        foreach ($memberSavings as $memberId => $savings) {
            $amount = ShuAllocationCalculator::proportionalAmount($totalAmount, (float) $savings, (float) $totalSavings);

            $distribution = $this->findOrMakeDistribution($period, (int) $memberId);
            $distribution->cooperative_id = $period->cooperative_id;
            $distribution->jasa_modal_amount = $amount;
            $distribution->total_amount = ($distribution->total_amount ?? 0) + $amount;
            $distribution->status = 'pending';
            $distribution->save();

            $distributed++;
            $totalDistributed += $amount;
        }

        return [
            'count' => $distributed,
            'total_distributed' => $totalDistributed,
        ];
    }

    /**
     * Bagikan Jasa Usaha berdasarkan transaksi anggota (pembelian + pinjaman)
     *
     * @return array ['count' => int, 'total_distributed' => float]
     */
    protected function distributeJasaUsaha(ShuPeriod $period, float $totalAmount): array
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

        // 2. Transaksi pinjaman (Loan disbursement)
        $loanTransactions = Loan::where('cooperative_id', $period->cooperative_id)
            ->whereNotNull('member_id')
            ->whereBetween('disbursement_date', [$startDate, $endDate])
            ->where('status', 'disbursed')
            ->select('member_id', DB::raw('SUM(amount) as total'))
            ->groupBy('member_id')
            ->get()
            ->keyBy('member_id');

        // Gabungkan semua transaksi per anggota
        $memberTransactions = [];
        $allMemberIds = collect()
            ->merge($orderTransactions->keys())
            ->merge($posTransactions->keys())
            ->merge($loanTransactions->keys())
            ->unique();

        foreach ($allMemberIds as $memberId) {
            $orderTotal = $orderTransactions->get($memberId)?->total ?? 0;
            $posTotal = $posTransactions->get($memberId)?->total ?? 0;
            $loanTotal = $loanTransactions->get($memberId)?->total ?? 0;
            $memberTransactions[$memberId] = $orderTotal + $posTotal + $loanTotal;
        }

        if (empty($memberTransactions)) {
            Log::warning('ShuDistributionService: Tidak ada transaksi anggota untuk Jasa Usaha.');

            return ['count' => 0, 'total_distributed' => 0];
        }

        // Hitung total transaksi
        $totalTransactions = array_sum($memberTransactions);

        if ($totalTransactions <= 0) {
            Log::warning('ShuDistributionService: Total transaksi = 0, tidak dapat membagikan Jasa Usaha.');

            return ['count' => 0, 'total_distributed' => 0];
        }

        // Bagikan Jasa Usaha proporsional
        $distributed = 0;
        $totalDistributed = 0;

        foreach ($memberTransactions as $memberId => $transactions) {
            $amount = ShuAllocationCalculator::proportionalAmount(
                $totalAmount,
                (float) $transactions,
                (float) $totalTransactions,
            );

            $distribution = $this->findOrMakeDistribution($period, (int) $memberId);
            $distribution->cooperative_id = $period->cooperative_id;
            $distribution->jasa_usaha_amount = $amount;
            $distribution->total_amount = ($distribution->total_amount ?? 0) + $amount;
            $distribution->status = 'pending';
            $distribution->save();

            $distributed++;
            $totalDistributed += $amount;
        }

        return [
            'count' => $distributed,
            'total_distributed' => $totalDistributed,
        ];
    }

    /**
     * Ambil distribusi aktif/soft-deleted, atau buat baru.
     * Soft-deleted di-restore agar unique (shu_period_id, member_id) tidak bentrok.
     */
    protected function findOrMakeDistribution(ShuPeriod $period, int $memberId): ShuDistribution
    {
        $distribution = ShuDistribution::withTrashed()->firstOrNew([
            'shu_period_id' => $period->id,
            'member_id' => $memberId,
        ]);

        if ($distribution->exists && $distribution->trashed()) {
            $distribution->restore();
            $distribution->jasa_modal_amount = 0;
            $distribution->jasa_usaha_amount = 0;
            $distribution->total_amount = 0;
            $distribution->status = 'pending';
            $distribution->approved_at = null;
            $distribution->approved_by = null;
            $distribution->paid_at = null;
            $distribution->paid_by = null;
        }

        return $distribution;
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
