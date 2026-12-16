<?php

namespace App\Console\Commands;

use App\Models\DeliveryTracking;
use App\Models\Order;
use App\Services\OrderLifecycleService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class AutoCompleteDeliveredOrders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'order:auto-complete-delivered 
                            {--days=1 : Number of days after delivered status to auto-complete}
                            {--dry-run : Run without actually updating orders}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Auto-complete orders that have been in delivered status for X days (default: 1 day / 24 hours)';

    protected OrderLifecycleService $lifecycleService;

    public function __construct(OrderLifecycleService $lifecycleService)
    {
        parent::__construct();
        $this->lifecycleService = $lifecycleService;
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = (int) $this->option('days');
        $dryRun = $this->option('dry-run');

        $daysLabel = $days == 1 ? '1 hari (24 jam)' : "{$days} hari";
        $this->info("Memulai auto-complete order yang sudah delivered lebih dari {$daysLabel}...");

        if ($dryRun) {
            $this->warn('DRY RUN MODE - Tidak ada perubahan yang akan dibuat');
        }

        $cutoff = now()->subDays($days);

        // Waktu sampai diambil dari tracking 'delivered' terakhir; pesanan tanpa tracking dilewati.
        $deliveredAtByOrder = DeliveryTracking::query()
            ->where('status', DeliveryTracking::STATUS_DELIVERED)
            ->whereRelation('order', 'status', 'delivered')
            ->orderBy('created_at')
            ->get(['order_id', 'created_at'])
            ->pluck('created_at', 'order_id')
            ->filter(fn (Carbon $deliveredAt): bool => $deliveredAt->lte($cutoff));

        $ordersToComplete = Order::query()
            ->whereKey($deliveredAtByOrder->keys())
            ->where('status', 'delivered')
            ->get();

        if ($ordersToComplete->isEmpty()) {
            $this->info('Tidak ada order yang perlu di-auto-complete.');

            return Command::SUCCESS;
        }

        $this->info("Ditemukan {$ordersToComplete->count()} order yang perlu di-auto-complete.");

        $count = 0;
        $errors = 0;

        foreach ($ordersToComplete as $order) {
            try {
                $deliveredAt = $deliveredAtByOrder[$order->id]->format('Y-m-d H:i');

                if ($dryRun) {
                    $this->line(
                        "[DRY RUN] Order #{$order->id} ({$order->order_number}) akan di-complete. ".
                            "Delivered: {$deliveredAt}"
                    );
                    $count++;

                    continue;
                }

                // Lifecycle service locks the order, validates status, and wraps the
                // update in a transaction. OrderObserver still handles delivery fee transfer.
                $this->lifecycleService->confirmDelivery($order);

                $count++;
                $this->line(
                    "✓ Order #{$order->id} ({$order->order_number}) telah di-auto-complete. ".
                        "Delivered: {$deliveredAt}"
                );

                Log::info(
                    "AutoCompleteDeliveredOrders: Order #{$order->id} ({$order->order_number}) ".
                        "auto-completed, delivered at {$deliveredAt}"
                );
            } catch (\Exception $e) {
                $errors++;
                $this->error(
                    "✗ Gagal auto-complete Order #{$order->id} ({$order->order_number}): ".$e->getMessage()
                );
                Log::error(
                    "AutoCompleteDeliveredOrders: Failed to auto-complete order #{$order->id}: ".$e->getMessage()
                );
            }
        }

        $this->newLine();
        $this->info("Selesai! Total {$count} order di-auto-complete.");

        if ($errors > 0) {
            $this->warn("Terjadi {$errors} error saat proses auto-complete.");
        }

        if ($count > 0) {
            Log::info("AutoCompleteDeliveredOrders: Successfully auto-completed {$count} orders after {$days} days");
        }

        return Command::SUCCESS;
    }
}
