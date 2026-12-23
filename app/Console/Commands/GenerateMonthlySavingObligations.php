<?php

namespace App\Console\Commands;

use App\Exceptions\SavingOperationException;
use App\Models\SavingType;
use App\Services\SavingObligationBulkService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class GenerateMonthlySavingObligations extends Command
{
    protected $signature = 'saving:generate-obligations';

    protected $description = 'Buat dan rilis tagihan simpanan bulan berjalan untuk jenis dengan tagihan otomatis';

    public function handle(SavingObligationBulkService $obligations): int
    {
        $year = now()->year;
        $month = now()->month;
        $failed = 0;

        $typeIdsByCooperative = SavingType::query()
            ->where('is_active', true)
            ->where('is_auto_generate_monthly', true)
            ->whereHas('cooperative', fn ($query) => $query->where('status', 'active'))
            ->get(['id', 'cooperative_id'])
            ->groupBy('cooperative_id');

        foreach ($typeIdsByCooperative as $cooperativeId => $types) {
            try {
                $generated = $obligations->generateMonthly($cooperativeId, $year, $month);

                // Hanya jenis otomatis, agar draf tagihan manual pengurus tidak ikut terkirim.
                $released = $obligations->releaseAll($cooperativeId, $year, $month, $types->modelKeys())->released;

                $this->info("Koperasi #{$cooperativeId}: {$generated->created} dibuat, {$released} dirilis.");

                if ($generated->errors !== []) {
                    Log::warning("Tagihan simpanan otomatis koperasi #{$cooperativeId}: ".implode('; ', $generated->errors));
                }
            } catch (SavingOperationException $exception) {
                // Belum ada anggota aktif atau tidak ada yang perlu dirilis.
                $this->line("Koperasi #{$cooperativeId}: {$exception->getMessage()}");
            } catch (\Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
