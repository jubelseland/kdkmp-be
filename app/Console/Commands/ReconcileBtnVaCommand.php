<?php

namespace App\Console\Commands;

use App\Models\PaymentGatewayReconciliation;
use App\Services\PaymentGateway\BtnVaReconciliationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

class ReconcileBtnVaCommand extends Command
{
    protected $signature = 'payments:reconcile-btn-va
                            {--date= : Tanggal transaksi (Y-m-d, WIB). Default: kemarin}';

    protected $description = 'Rekonsiliasi pembayaran VA BTN dengan laporan bank (/transfer-va/report)';

    public function handle(BtnVaReconciliationService $reconciliationService): int
    {
        try {
            $date = $this->option('date')
                ? Carbon::createFromFormat('Y-m-d', (string) $this->option('date'))->startOfDay()
                : now()->subDay()->startOfDay();
        } catch (Throwable) {
            $this->components->error('Format --date harus Y-m-d, contoh 2026-10-04.');

            return self::FAILURE;
        }

        $reconciliation = $reconciliationService->reconcile($date);

        $this->components->twoColumnDetail('Tanggal', $date->toDateString());
        $this->components->twoColumnDetail('Status', $reconciliation->status);
        $this->components->twoColumnDetail('Transaksi di laporan BTN', (string) $reconciliation->bank_count);
        $this->components->twoColumnDetail('Transaksi lunas di sistem', (string) $reconciliation->local_count);
        $this->components->twoColumnDetail('Cocok', (string) $reconciliation->matched_count);
        $this->components->twoColumnDetail('Selisih', (string) $reconciliation->discrepancy_count);

        if ($reconciliation->status === PaymentGatewayReconciliation::STATUS_FAILED) {
            $this->components->error('Rekonsiliasi gagal: '.$reconciliation->error);

            return self::FAILURE;
        }

        if ($reconciliation->hasDiscrepancies()) {
            $this->table(
                ['Jenis', 'Nomor VA', 'Nominal', 'Waktu bayar', 'Session', 'Keterangan'],
                collect($reconciliation->discrepancies)->map(fn (array $item): array => [
                    $item['type'],
                    $item['virtual_account_no'],
                    $item['amount'],
                    $item['paid_at'] ?? '-',
                    $item['session_id'] ?? '-',
                    $item['note'],
                ])->all(),
            );
        } else {
            $this->components->info('Semua pembayaran cocok dengan laporan BTN.');
        }

        return self::SUCCESS;
    }
}
