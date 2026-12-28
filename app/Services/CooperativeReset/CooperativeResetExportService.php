<?php

namespace App\Services\CooperativeReset;

use App\Data\CooperativeResetExport;
use App\Models\Cooperative;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Menyimpan semua baris yang akan dihapus saat reset ke satu berkas zip privat.
 *
 * Isi berkas: manifest.json dan data/{tabel}.jsonl (satu baris database per baris teks),
 * dengan urutan tabel di manifest sama dengan urutan hapus. Pemulihan dilakukan dari urutan terbalik.
 */
class CooperativeResetExportService
{
    /**
     * Sesi dan token tidak perlu dipulihkan, dan berbahaya jika tersimpan di berkas.
     *
     * @var list<string>
     */
    private const SKIPPED_TABLES = ['sessions', 'personal_access_tokens', 'breezy_sessions'];

    public function includes(string $table): bool
    {
        return ! in_array($table, self::SKIPPED_TABLES, true);
    }

    public function export(Cooperative $cooperative): CooperativeResetExport
    {
        $directory = storage_path('app/private/cooperative-reset-tmp/'.Str::uuid());
        File::ensureDirectoryExists($directory);

        try {
            // Satu transaksi agar semua tabel terbaca dari keadaan data yang sama.
            $rows = DB::transaction(fn (): array => $this->dumpTables($cooperative, $directory));

            $zipPath = $this->zip($cooperative, $directory, $rows);

            return new CooperativeResetExport(
                disk: $disk = (string) config('backup.backup.destination.disks.0'),
                path: $this->upload($cooperative, $disk, $zipPath),
                rows: $rows,
            );
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /**
     * @return array<string, int>
     */
    private function dumpTables(Cooperative $cooperative, string $directory): array
    {
        $rows = [];

        foreach ((new CooperativeResetPlan($cooperative))->steps() as $table => $step) {
            if (! $this->includes($table)) {
                continue;
            }

            $handle = fopen("{$directory}/{$table}.jsonl", 'wb');
            $total = 0;

            foreach ($step['query']()->cursor() as $row) {
                fwrite($handle, json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n");
                $total++;
            }

            fclose($handle);

            if ($total > 0) {
                $rows[$table] = $total;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, int>  $rows
     */
    private function zip(Cooperative $cooperative, string $directory, array $rows): string
    {
        $zipPath = "{$directory}/export.zip";
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Berkas ekspor tidak bisa dibuat.');
        }

        $zip->addFromString('manifest.json', json_encode([
            'cooperative' => DB::table('cooperatives')->where('id', $cooperative->id)->first(),
            'exported_at' => now()->toIso8601String(),
            'tables' => $rows,
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        foreach (array_keys($rows) as $table) {
            $zip->addFile("{$directory}/{$table}.jsonl", "data/{$table}.jsonl");
        }

        if (! $zip->close()) {
            throw new RuntimeException('Berkas ekspor gagal ditulis.');
        }

        return $zipPath;
    }

    private function upload(Cooperative $cooperative, string $disk, string $zipPath): string
    {
        $path = sprintf('cooperative-reset/%d/%s-%s.zip', $cooperative->id, now()->format('Ymd-His'), Str::random(16));
        $stream = fopen($zipPath, 'rb');

        try {
            $stored = Storage::disk($disk)->put($path, $stream, ['visibility' => 'private']);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        // Reset tidak boleh lanjut tanpa salinan yang utuh.
        if (! $stored || Storage::disk($disk)->size($path) !== filesize($zipPath)) {
            throw new RuntimeException("Ekspor gagal disimpan ke disk {$disk}.");
        }

        return $path;
    }
}
