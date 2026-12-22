<?php

namespace App\Services\CooperativeReset;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Berkas unggahan milik data yang direset: disalin ke disk backup sebelum database dihapus,
 * lalu aslinya dihapus setelah penghapusan database berhasil.
 */
class CooperativeResetFileService
{
    /**
     * Semua kolom berisi path berkas, termasuk di tabel yang dipertahankan,
     * supaya berkas yang masih dipakai tidak ikut terhapus.
     *
     * @var array<string, list<string>>
     */
    public const FILE_COLUMNS = [
        'articles' => ['featured_image'],
        'cooperative_documents' => ['file_path'],
        'cooperative_monitoring_finding_submissions' => ['file_paths'],
        'cooperative_monitoring_findings' => ['evidence_path'],
        'cooperative_monitorings' => ['attachment_paths', 'photo_paths'],
        'cooperatives' => ['logo', 'ad_file', 'art_file'],
        'couriers' => ['photo', 'ktp'],
        'delivery_trackings' => ['photo'],
        'loan_payments' => ['transfer_proof'],
        'loans' => ['collateral_file'],
        'member_documents' => ['file_path'],
        'members' => ['profile_photo'],
        'onboarding_steps' => ['media_path'],
        'orders' => ['transfer_proof', 'prescription_file'],
        'partners' => ['logo'],
        'payment_methods' => ['icon'],
        'product_categories' => ['icon'],
        'products' => ['images'],
        'program_packages' => ['images'],
        'program_transactions' => ['transfer_proof'],
        'program_types' => ['icon'],
        'rat_meetings' => ['board_report_path', 'supervisor_report_path', 'work_plan_path'],
        'saving_transactions' => ['transfer_proof'],
        'stores' => ['logo'],
        'users' => ['avatar_url'],
    ];

    /**
     * Salin berkas milik data yang akan dihapus. Gagal menyalin membatalkan reset.
     *
     * @return list<string> path yang sudah punya salinan
     */
    public function preserve(CooperativeResetPlan $plan, string $backupDisk, string $directory): array
    {
        $preserved = [];

        foreach ($this->pathsOfPlan($plan) as $path) {
            $source = $this->sourceDisk($path);

            if ($source === null) {
                continue;
            }

            $stream = Storage::disk($source)->readStream($path);
            $copied = is_resource($stream)
                && Storage::disk($backupDisk)->writeStream("{$directory}/{$path}", $stream, ['visibility' => 'private']);

            if (is_resource($stream)) {
                fclose($stream);
            }

            if (! $copied) {
                throw new RuntimeException("Berkas {$path} gagal disalin. Reset dibatalkan.");
            }

            $preserved[] = $path;
        }

        return $preserved;
    }

    /**
     * Hapus berkas asli yang tidak lagi dirujuk baris mana pun. Panggil setelah transaksi database selesai.
     *
     * @param  list<string>  $paths
     * @return array{deleted: int, failed: int}
     */
    public function purge(array $paths): array
    {
        $orphans = array_diff($paths, $this->referencedPaths());
        $failed = [];

        foreach ($orphans as $path) {
            foreach ($this->sourceDisks() as $disk) {
                try {
                    if (Storage::disk($disk)->exists($path) && ! Storage::disk($disk)->delete($path)) {
                        $failed[] = $path;
                    }
                } catch (Throwable) {
                    $failed[] = $path;
                }
            }
        }

        $failed = array_values(array_unique($failed));

        if ($failed !== []) {
            Log::warning('Berkas koperasi yang direset gagal dihapus.', ['paths' => $failed]);
        }

        return ['deleted' => count($orphans) - count($failed), 'failed' => count($failed)];
    }

    /**
     * @return list<string>
     */
    private function pathsOfPlan(CooperativeResetPlan $plan): array
    {
        $paths = [];

        foreach ($plan->steps() as $table => $step) {
            foreach (self::FILE_COLUMNS[$table] ?? [] as $column) {
                foreach ($step['query']()->whereNotNull($column)->pluck($column) as $value) {
                    array_push($paths, ...$this->pathsFrom((string) $value));
                }
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * @return list<string>
     */
    private function referencedPaths(): array
    {
        $paths = [];

        foreach (self::FILE_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                foreach (DB::table($table)->whereNotNull($column)->select($column)->cursor() as $row) {
                    array_push($paths, ...$this->pathsFrom((string) $row->{$column}));
                }
            }
        }

        return $paths;
    }

    /**
     * Satu nilai kolom bisa berupa path tunggal atau daftar path dalam JSON.
     *
     * @return list<string>
     */
    private function pathsFrom(string $value): array
    {
        $decoded = json_decode($value, true);
        $values = is_array($decoded) ? $decoded : [$value];
        $paths = [];

        array_walk_recursive($values, function (mixed $item) use (&$paths): void {
            // Tautan luar bukan berkas kita.
            if (is_string($item) && $item !== '' && ! str_contains($item, '://')) {
                $paths[] = ltrim($item, '/');
            }
        });

        return $paths;
    }

    /**
     * @return list<string>
     */
    private function sourceDisks(): array
    {
        return array_values(array_unique(['s3', (string) config('filesystems.default')]));
    }

    private function sourceDisk(string $path): ?string
    {
        foreach ($this->sourceDisks() as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }
}
