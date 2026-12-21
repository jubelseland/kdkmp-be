<?php

namespace App\Console\Commands;

use App\Models\JournalEntry;
use App\Models\SavingTransaction;
use App\Models\ShuPeriod;
use App\Services\ShuPayoutService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pemeriksaan baca-saja atas data akuntansi lama yang terdampak perbaikan Tahap 1.
 * Tidak mengubah data apa pun.
 */
class AuditAccountingIntegrity extends Command
{
    protected $signature = 'accounting:audit-integrity {--cooperative= : Batasi ke satu koperasi (ID)}';

    protected $description = 'Cek baca-saja: jurnal pembalik lama, pencairan SHU yang salah tercatat, dan periode SHU berpajak estimasi/rugi, dan saldo awal otomatis yang membuat saldo dobel';

    public function handle(): int
    {
        $coopId = $this->option('cooperative') !== null ? (int) $this->option('cooperative') : null;

        $this->checkLegacyReversedJournals($coopId);
        $this->checkShuPayoutsBookedAsCash($coopId);
        $this->checkShuPeriods($coopId);
        $this->checkShuDistributionJournalsToSavings($coopId);
        $this->checkGeneratedCarryForwardJournals($coopId);

        $this->newLine();
        $this->info('Selesai. Tidak ada data yang diubah.');

        return self::SUCCESS;
    }

    /** Jurnal saldo awal hasil pembuatan otomatis tahunan menghitung saldo lama dua kali bila diposting. */
    protected function checkGeneratedCarryForwardJournals(?int $coopId): void
    {
        $this->newLine();
        $this->info('5. Jurnal saldo awal otomatis (saldo dobel)');

        $rows = JournalEntry::query()
            ->where('journal_type', 'opening_balance')
            ->where('notes', 'like', JournalEntry::GENERATED_CARRY_FORWARD_NOTE.'%')
            ->when($coopId, fn ($q) => $q->where('cooperative_id', $coopId))
            // Yang sudah dibalik tidak lagi memengaruhi saldo.
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('journal_entries as r')
                ->whereColumn('r.reference_id', 'journal_entries.id')
                ->where('r.reference_type', 'journal_entry')
                ->where('r.status', 'posted')
                ->whereNull('r.deleted_at'))
            ->orderBy('cooperative_id')->orderBy('journal_date')
            ->get();

        if ($rows->isEmpty()) {
            $this->line('   Tidak ada.');

            return;
        }

        $this->table(
            ['Koperasi', 'Jurnal', 'Tanggal', 'Status', 'Tindakan'],
            $rows->map(fn (JournalEntry $journal): array => [
                $journal->cooperative_id, $journal->journal_number, $journal->journal_date->toDateString(), $journal->status,
                $journal->status === 'draft' ? 'Hapus; jangan diposting' : 'SALDO DOBEL: batalkan jurnal ini, lalu periksa neraca',
            ])->all()
        );
    }

    /**
     * Jurnal asli berstatus "reversed" (cara lama) dikeluarkan dari laporan. Bila pembaliknya sudah
     * diposting, laporan hanya menghitung pembaliknya sehingga saldo bergeser.
     */
    protected function checkLegacyReversedJournals(?int $coopId): void
    {
        $this->newLine();
        $this->info('1. Jurnal lama berstatus "reversed"');

        $rows = DB::table('journal_entries as o')
            ->leftJoin('journal_entries as r', function ($join): void {
                $join->on('r.reference_id', '=', 'o.id')
                    ->where('r.reference_type', '=', 'journal_entry')
                    ->whereNull('r.deleted_at');
            })
            ->where('o.status', 'reversed')
            ->whereNull('o.deleted_at')
            ->when($coopId, fn ($q) => $q->where('o.cooperative_id', $coopId))
            ->orderBy('o.cooperative_id')->orderBy('o.journal_date')
            ->get([
                'o.id', 'o.cooperative_id', 'o.journal_number', 'o.journal_date',
                'r.journal_number as reversal_number', 'r.status as reversal_status',
                DB::raw('(select coalesce(sum(debit_amount),0) from journal_entry_details d where d.journal_entry_id = o.id) as amount'),
            ]);

        if ($rows->isEmpty()) {
            $this->line('   Tidak ada.');

            return;
        }

        $this->table(
            ['Koperasi', 'Jurnal asli', 'Tanggal', 'Nilai', 'Pembalik', 'Status pembalik', 'Dampak'],
            $rows->map(fn ($r): array => [
                $r->cooperative_id, $r->journal_number, $r->journal_date, number_format((float) $r->amount, 0, ',', '.'),
                $r->reversal_number ?? '-', $r->reversal_status ?? '-',
                match ($r->reversal_status) {
                    'posted' => 'SALAH: hanya pembalik terhitung; asli perlu dikembalikan ke posted',
                    'draft' => 'Netral sekarang; jangan posting pembalik sebelum asli dikembalikan',
                    default => 'Asli tidak terhitung dan tak ada pembalik; periksa manual',
                },
            ])->all()
        );
    }

    /**
     * Pencairan SHU ke simpanan lama dijurnal sebagai Debit Kas/Bank, padahal tidak ada uang masuk.
     */
    protected function checkShuPayoutsBookedAsCash(?int $coopId): void
    {
        $this->newLine();
        $this->info('2. Pencairan SHU yang dijurnal lewat Kas/Bank');

        $cashAccountIds = DB::table('chart_of_accounts')->whereIn('code', ['1101', '1102'])->pluck('id');

        $rows = DB::table('saving_transactions as t')
            ->join('journal_entries as j', function ($join): void {
                $join->on('j.reference_id', '=', 't.id')
                    ->where('j.reference_type', '=', SavingTransaction::class)
                    ->whereNull('j.deleted_at');
            })
            ->join('journal_entry_details as d', 'd.journal_entry_id', '=', 'j.id')
            ->where('t.description', 'like', 'Pencairan SHU Periode%')
            ->where('t.description', 'not like', '%'.ShuPayoutService::PAYOUT_MARKER.'%')
            ->whereIn('d.chart_of_account_id', $cashAccountIds)
            ->where('d.debit_amount', '>', 0)
            ->when($coopId, fn ($q) => $q->where('t.cooperative_id', $coopId))
            ->orderBy('t.cooperative_id')->orderBy('t.transaction_date')
            ->get(['t.cooperative_id', 't.reference_number', 't.transaction_date', 'j.journal_number', 'j.status', 'd.debit_amount']);

        if ($rows->isEmpty()) {
            $this->line('   Tidak ada.');

            return;
        }

        $this->table(
            ['Koperasi', 'Transaksi', 'Tanggal', 'Jurnal', 'Status', 'Nilai ke Kas/Bank'],
            $rows->map(fn ($r): array => [
                $r->cooperative_id, $r->reference_number, $r->transaction_date, $r->journal_number, $r->status,
                number_format((float) $r->debit_amount, 0, ',', '.'),
            ])->all()
        );
        $this->warn('   Total salah catat: Rp '.number_format((float) $rows->sum('debit_amount'), 0, ',', '.').' (Kas/Bank terlalu besar; perlu jurnal koreksi Dr 2114 / Cr Kas atau Bank sesuai akun yang kena).');
    }

    /**
     * Jurnal pembagian SHU lama yang langsung mengkredit Simpanan Sukarela (2101). Pencairan ke simpanan
     * kemudian mengkredit 2101 lagi sehingga simpanan tercatat dua kali.
     */
    protected function checkShuDistributionJournalsToSavings(?int $coopId): void
    {
        $this->newLine();
        $this->info('4. Jurnal pembagian SHU yang mengkredit Simpanan Sukarela langsung');

        $savingAccountIds = DB::table('chart_of_accounts')->where('code', '2101')->pluck('id');

        $rows = DB::table('journal_entries as j')
            ->join('journal_entry_details as d', 'd.journal_entry_id', '=', 'j.id')
            ->where('j.reference_type', ShuPeriod::class)
            ->whereNull('j.deleted_at')
            ->whereIn('d.chart_of_account_id', $savingAccountIds)
            ->where('d.credit_amount', '>', 0)
            ->when($coopId, fn ($q) => $q->where('j.cooperative_id', $coopId))
            ->orderBy('j.cooperative_id')
            ->get(['j.cooperative_id', 'j.journal_number', 'j.journal_date', 'j.status', 'd.credit_amount']);

        if ($rows->isEmpty()) {
            $this->line('   Tidak ada.');

            return;
        }

        $this->table(
            ['Koperasi', 'Jurnal', 'Tanggal', 'Status', 'Kredit ke 2101'],
            $rows->map(fn ($r): array => [$r->cooperative_id, $r->journal_number, $r->journal_date, $r->status, number_format((float) $r->credit_amount, 0, ',', '.')])->all()
        );
    }

    /**
     * Periode SHU yang pajaknya hanya estimasi (tidak ada jurnal 5210) atau SHU-nya rugi namun sudah dibagikan.
     */
    protected function checkShuPeriods(?int $coopId): void
    {
        $this->newLine();
        $this->info('3. Periode SHU berpajak estimasi atau rugi');

        $taxAccountIds = DB::table('chart_of_accounts')->where('code', '5210')->pluck('id');

        $periods = DB::table('shu_periods')
            ->whereNull('deleted_at')
            ->whereIn('status', ['calculated', 'distributed', 'closed'])
            ->when($coopId, fn ($q) => $q->where('cooperative_id', $coopId))
            ->orderBy('cooperative_id')->orderBy('period_year')
            ->get();

        $flagged = [];

        foreach ($periods as $p) {
            $booked = (float) DB::table('journal_entry_details as d')
                ->join('journal_entries as j', 'j.id', '=', 'd.journal_entry_id')
                ->where('j.cooperative_id', $p->cooperative_id)
                ->where('j.status', 'posted')
                ->whereNull('j.deleted_at')
                ->whereBetween('j.journal_date', [$p->period_start_date, $p->period_end_date])
                ->whereIn('d.chart_of_account_id', $taxAccountIds)
                ->selectRaw('coalesce(sum(d.debit_amount - d.credit_amount), 0) as net')
                ->value('net');

            $issues = [];
            if ((float) $p->shu_before_tax > 0 && $booked < 0.01) {
                $issues[] = 'pajak estimasi (5210 belum dijurnal)';
            }
            if ((float) $p->shu_amount <= 0 && $p->status !== 'calculated') {
                $issues[] = 'SHU nol/negatif tetapi status '.$p->status;
            }

            if ($issues !== []) {
                $flagged[] = [
                    $p->cooperative_id, $p->period_year, $p->status,
                    number_format((float) $p->tax_amount, 0, ',', '.'), number_format($booked, 0, ',', '.'),
                    number_format((float) $p->shu_amount, 0, ',', '.'), implode('; ', $issues),
                ];
            }
        }

        if ($flagged === []) {
            $this->line('   Tidak ada.');

            return;
        }

        $this->table(['Koperasi', 'Tahun', 'Status', 'Pajak di SHU', 'Pajak di buku', 'SHU', 'Masalah'], $flagged);
    }
}
