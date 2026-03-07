<?php

namespace App\Console\Commands;

use App\Models\DeliveryTracking;
use App\Models\Order;
use App\Repositories\OrderRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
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

    protected OrderRepository $orderRepository;

    public function __construct(OrderRepository $orderRepository)
    {
        parent::__construct();
        $this->orderRepository = $orderRepository;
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

        // Calculate cutoff date
        $cutoffDate = now()->subDays($days)->startOfDay();

        // Find orders with status 'delivered' that have a delivered tracking older than X days
        // We use a simpler approach: find all delivered orders and filter by latest tracking date
        $allDeliveredOrders = Order::where('status', 'delivered')
            ->with(['courier'])
            ->get();

        // Filter orders where the latest delivered tracking is older than X days
        $ordersToComplete = $allDeliveredOrders->filter(function ($order) use ($cutoffDate, $days) {
            // Get the latest delivered tracking for this order
            $latestDeliveredTracking = DeliveryTracking::where('order_id', $order->id)
                ->where('status', DeliveryTracking::STATUS_DELIVERED)
                ->orderBy('created_at', 'desc')
                ->first();

            if (!$latestDeliveredTracking) {
                return false;
            }

            // Check if delivered more than X days ago
            $deliveredDate = $latestDeliveredTracking->created_at->startOfDay();
            $daysSinceDelivered = now()->startOfDay()->diffInDays($deliveredDate);

            return $daysSinceDelivered >= $days && $deliveredDate <= $cutoffDate;
        });

        if ($ordersToComplete->isEmpty()) {
            $this->info('Tidak ada order yang perlu di-auto-complete.');
            return Command::SUCCESS;
        }

        $this->info("Ditemukan {$ordersToComplete->count()} order yang perlu di-auto-complete.");

        $count = 0;
        $errors = 0;

        foreach ($ordersToComplete as $order) {
            try {
                // Get the delivery tracking to check when it was delivered
                $deliveredTracking = DeliveryTracking::where('order_id', $order->id)
                    ->where('status', DeliveryTracking::STATUS_DELIVERED)
                    ->orderBy('created_at', 'desc')
                    ->first();

                if (!$deliveredTracking) {
                    $this->warn("Order #{$order->id} ({$order->order_number}) tidak memiliki tracking delivered. Skip.");
                    continue;
                }

                $deliveredDate = $deliveredTracking->created_at->startOfDay();
                $daysSinceDelivered = now()->startOfDay()->diffInDays($deliveredDate);

                if ($daysSinceDelivered < $days) {
                    continue; // Skip if not yet X days
                }

                if ($dryRun) {
                    $this->line(
                        "[DRY RUN] Order #{$order->id} ({$order->order_number}) akan di-complete. " .
                            "Delivered: {$deliveredDate->format('Y-m-d')} ({$daysSinceDelivered} hari lalu)"
                    );
                    $count++;
                    continue;
                }

                DB::beginTransaction();

                try {
                    // Use OrderRepository method to ensure proper flow
                    // This will trigger OrderObserver which handles delivery fee transfer
                    $this->orderRepository->confirmDelivery($order);

                    $count++;
                    $this->line(
                        "✓ Order #{$order->id} ({$order->order_number}) telah di-auto-complete. " .
                            "Delivered: {$deliveredDate->format('Y-m-d')} ({$daysSinceDelivered} hari lalu)"
                    );

                    Log::info(
                        "AutoCompleteDeliveredOrders: Order #{$order->id} ({$order->order_number}) " .
                            "auto-completed after {$daysSinceDelivered} days in delivered status"
                    );

                    DB::commit();
                } catch (\Exception $e) {
                    DB::rollBack();
                    throw $e;
                }
            } catch (\Exception $e) {
                $errors++;
                $this->error(
                    "✗ Gagal auto-complete Order #{$order->id} ({$order->order_number}): " . $e->getMessage()
                );
                Log::error(
                    "AutoCompleteDeliveredOrders: Failed to auto-complete order #{$order->id}: " . $e->getMessage()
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
