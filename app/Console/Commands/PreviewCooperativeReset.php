<?php

namespace App\Console\Commands;

use App\Models\Cooperative;
use App\Services\CooperativeReset\CooperativeResetExportService;
use App\Services\CooperativeReset\CooperativeResetPreviewService;
use Illuminate\Console\Command;

class PreviewCooperativeReset extends Command
{
    protected $signature = 'cooperative:reset-preview {cooperative : ID atau slug koperasi}
        {--export : Simpan data yang akan terhapus ke berkas privat}';

    protected $description = 'Hitung data yang akan terhapus jika koperasi direset (tidak menghapus apa pun)';

    public function handle(CooperativeResetPreviewService $previewService, CooperativeResetExportService $exportService): int
    {
        $key = (string) $this->argument('cooperative');

        $cooperative = Cooperative::query()
            ->where(ctype_digit($key) ? 'id' : 'slug', $key)
            ->first();

        if (! $cooperative) {
            $this->error("Koperasi {$key} tidak ditemukan.");

            return self::FAILURE;
        }

        $preview = $previewService->preview($cooperative);
        $rows = [];

        foreach ($preview->counts as $group => $tables) {
            foreach ($tables as $table => $total) {
                $rows[] = [$group, $table, $total];
            }
        }

        $this->info("{$cooperative->name}: {$preview->total()} baris akan terhapus.");
        $this->table(['Kelompok', 'Tabel', 'Baris'], $rows);

        foreach ($preview->warnings as $warning) {
            $this->warn($warning);
        }

        foreach ($preview->blockers as $blocker) {
            $this->error($blocker);
        }

        if ($this->option('export')) {
            $export = $exportService->export($cooperative);

            $this->info("{$export->total()} baris diekspor ke disk {$export->disk}: {$export->path}");
        }

        return self::SUCCESS;
    }
}
