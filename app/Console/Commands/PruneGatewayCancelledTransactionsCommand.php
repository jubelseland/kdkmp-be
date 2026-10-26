<?php

namespace App\Console\Commands;

use App\Models\LoanPayment;
use App\Models\Order;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\PaymentGatewaySession;
use App\Models\ProgramTransaction;
use App\Models\SavingTransaction;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PruneGatewayCancelledTransactionsCommand extends Command
{
    protected $signature = 'payments:prune-cancelled-transactions
                            {--days=90 : Umur minimal (hari) sejak dibatalkan otomatis}
                            {--dry-run : Hanya hitung, tanpa menghapus}';

    protected $description = 'Soft delete transaksi yang dibatalkan otomatis karena VA kedaluwarsa/gagal setelah masa retensi';

    /**
     * @var array<class-string<Model>, array{label: string, status_column: string}>
     */
    private const PAYABLES = [
        SavingTransaction::class => ['label' => 'Transaksi simpanan', 'status_column' => 'confirmation_status'],
        ProgramTransaction::class => ['label' => 'Transaksi program', 'status_column' => 'confirmation_status'],
        LoanPayment::class => ['label' => 'Pembayaran pinjaman', 'status_column' => 'status'],
        Order::class => ['label' => 'Order', 'status_column' => 'status'],
    ];

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subDays($days);
        $rows = [];

        foreach (self::PAYABLES as $modelClass => $config) {
            $query = $modelClass::query()
                ->gatewayCancelledBefore($cutoff)
                ->where($config['status_column'], 'cancelled')
                ->whereNotIn('id', $this->idsAwaitingReview($modelClass));

            $count = $dryRun ? $query->count() : $this->softDelete($query);
            $rows[] = [$config['label'], $count];
        }

        $this->table(['Jenis', $dryRun ? 'Akan dihapus' : 'Dihapus (soft delete)'], $rows);
        $this->components->info(sprintf(
            '%s transaksi dibatalkan otomatis sebelum %s.',
            $dryRun ? '[dry-run] Dihitung' : 'Selesai membersihkan',
            $cutoff->toDateString(),
        ));

        return self::SUCCESS;
    }

    /**
     * Transaksi yang pembayarannya masih di antrean tinjau tidak boleh dihapus (admin bisa settle ulang).
     *
     * @param  class-string<Model>  $modelClass
     * @return list<int>
     */
    private function idsAwaitingReview(string $modelClass): array
    {
        $sessions = PaymentGatewaySession::query()
            ->where('payable_type', (new $modelClass)->getMorphClass())
            ->whereIn('id', PaymentGatewayCallbackEvent::query()->needsReview()->select('payment_gateway_session_id'))
            ->get(['payable_id', 'request_payload']);

        return $sessions
            ->flatMap(fn (PaymentGatewaySession $session): array => [
                (int) $session->payable_id,
                ...array_map('intval', (array) data_get($session->request_payload, 'sibling_payable_ids', [])),
            ])
            ->unique()
            ->values()
            ->all();
    }

    private function softDelete(Builder $query): int
    {
        $deleted = 0;

        $query->chunkById(200, function ($models) use (&$deleted): void {
            foreach ($models as $model) {
                $model->delete();
                $deleted++;
            }
        });

        return $deleted;
    }
}
