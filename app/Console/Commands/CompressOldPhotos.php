<?php

namespace App\Console\Commands;

use App\Services\ImageCompressor;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Throwable;

class CompressOldPhotos extends Command
{
    private const DRY_RUN_THRESHOLD_BYTES = 500 * 1024;

    /**
     * Foto asli ditimpa, jadi pastikan sudah ada backup bucket sebelum menjalankannya tanpa --dry-run.
     *
     * Examples:
     * php artisan photos:compress-old --dry-run
     * php artisan photos:compress-old members/profile_photos --limit=20
     *
     * @var string
     */
    protected $signature = 'photos:compress-old
        {directory? : Folder di disk, kosongkan untuk semua}
        {--disk=s3 : Disk tempat foto disimpan}
        {--limit= : Berhenti setelah sekian foto diperkecil}
        {--dry-run : Hitung foto JPEG di atas 500 KB tanpa mengubah apa pun}';

    /**
     * @var string
     */
    protected $description = 'Perkecil foto JPEG lama yang sudah tersimpan';

    public function handle(ImageCompressor $compressor): int
    {
        // Dua proses sekaligus berebut file yang sama; kunci ini lepas sendiri bila proses mati.
        $lock = fopen(storage_path('framework/cache/photos-compress-old.lock'), 'c');

        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->error('Kompres foto sedang berjalan di proses lain.');

            return self::FAILURE;
        }

        try {
            return $this->compressStoredPhotos($compressor);
        } finally {
            fclose($lock);
        }
    }

    private function compressStoredPhotos(ImageCompressor $compressor): int
    {
        $disk = Storage::disk($this->option('disk'));
        $limit = $this->option('limit') === null ? null : (int) $this->option('limit');
        $compressed = $failed = $bytesBefore = $bytesAfter = 0;

        foreach ($disk->allFiles($this->argument('directory')) as $file) {
            if (! preg_match('/\.jpe?g$/i', $file) || str_starts_with($file, 'livewire-tmp/')) {
                continue;
            }

            try {
                if ($this->option('dry-run')) {
                    $size = $disk->size($file);

                    if ($size > self::DRY_RUN_THRESHOLD_BYTES) {
                        $compressed++;
                        $bytesBefore += $size;
                    }

                    continue;
                }

                $sizes = $this->compressStoredPhoto($disk, $file, $compressor);
            } catch (Throwable $e) {
                report($e);
                $this->warn("Gagal: {$file} ({$e->getMessage()})");
                $failed++;

                continue;
            }

            if ($sizes === null) {
                continue;
            }

            $compressed++;
            $bytesBefore += $sizes[0];
            $bytesAfter += $sizes[1];

            if ($compressed % 500 === 0) {
                $this->line("{$compressed} foto, hemat ".Number::fileSize($bytesBefore - $bytesAfter, 2));
            }

            if ($compressed === $limit) {
                break;
            }
        }

        $this->info($this->option('dry-run')
            ? "{$compressed} foto di atas 500 KB, total ".Number::fileSize($bytesBefore, 2)
            : "{$compressed} foto diperkecil: ".Number::fileSize($bytesBefore, 2).' menjadi '.Number::fileSize($bytesAfter, 2));

        if ($failed > 0) {
            $this->error("{$failed} foto gagal diproses.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Unduh ke berkas sementara, perkecil, lalu unggah kembali ke path yang sama.
     *
     * @return array{int, int}|null Ukuran sebelum dan sesudah, atau null bila foto tidak diubah.
     */
    private function compressStoredPhoto(Filesystem $disk, string $file, ImageCompressor $compressor): ?array
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'photo');

        try {
            $source = $disk->readStream($file);

            if ($source === null || file_put_contents($temporaryPath, $source) === false) {
                throw new \RuntimeException('tidak bisa diunduh');
            }

            clearstatcache(true, $temporaryPath);
            $originalSize = filesize($temporaryPath);

            if (! $compressor->compress($temporaryPath)) {
                return null;
            }

            $compressedSize = filesize($temporaryPath);

            if (! $disk->put($file, file_get_contents($temporaryPath), $this->uploadOptions($disk, $file))) {
                throw new \RuntimeException('tidak bisa diunggah');
            }

            return [$originalSize, $compressedSize];
        } finally {
            @unlink($temporaryPath);
        }
    }

    /**
     * Pertahankan visibilitas asli; sebagian penyimpanan S3 (MinIO) tidak mendukung pembacaan ACL.
     *
     * @return array{visibility?: string}
     */
    private function uploadOptions(Filesystem $disk, string $file): array
    {
        try {
            return ['visibility' => $disk->getVisibility($file)];
        } catch (Throwable) {
            return [];
        }
    }
}
