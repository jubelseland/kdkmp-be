<?php

namespace App\Http\Controllers;

use App\Support\UploadHelper;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use League\Flysystem\WhitespacePathNormalizer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    /**
     * Arsip dan dump database tidak pernah termasuk berkas unggahan.
     */
    private const BLOCKED_EXTENSIONS = ['zip', 'gz', 'sql', 'dump', 'sqlite'];

    /**
     * Hanya jenis ini yang boleh dibuka langsung; sisanya diunduh agar skrip di dalamnya tidak jalan.
     */
    private const INLINE_TYPES = [...UploadHelper::IMAGE_TYPES, 'application/pdf'];

    public function show(string $path): StreamedResponse
    {
        $path = $this->normalizeKey($path);

        abort_if($this->isBackupOrArchive($path), 404);

        $disk = Storage::disk('s3');

        if (! $disk->exists($path)) {
            abort(404);
        }

        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
        $size = $disk->size($path);
        $filename = basename($path);
        $baseType = strtolower(trim(explode(';', $mimeType)[0]));
        $isSafeInline = in_array($baseType, self::INLINE_TYPES, true);
        $disposition = ! $isSafeInline || request()->boolean('download') ? 'attachment' : 'inline';

        // SVG tetap dikirim dengan jenisnya agar logo lama masih tampil lewat <img>.
        if (! $isSafeInline && $baseType !== 'image/svg+xml') {
            $mimeType = 'application/octet-stream';
        }

        return response()->stream(
            function () use ($disk, $path) {
                $stream = $disk->readStream($path);
                fpassthru($stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }
            },
            200,
            [
                'Content-Type' => $mimeType,
                'Content-Length' => $size,
                'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
                'Cache-Control' => 'public, max-age=86400',
            ]
        );
    }

    /**
     * Bentuk kunci yang sama dengan yang dipakai Flysystem, sehingga "..", "\\" dan "//" tidak meloloskan folder terlarang.
     */
    private function normalizeKey(string $path): string
    {
        try {
            return (new WhitespacePathNormalizer)->normalizePath($path);
        } catch (FilesystemException) {
            abort(404);
        }
    }

    private function isBackupOrArchive(string $path): bool
    {
        if (in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::BLOCKED_EXTENSIONS, true)) {
            return true;
        }

        $folders = [
            'database-backups',
            (string) config('filesystems.disks.backups-s3.root'),
            (string) config('backup.backup.name'),
        ];

        foreach ($folders as $folder) {
            $folder = trim($folder, '/');

            if ($folder !== '' && ($path === $folder || str_starts_with($path, $folder.'/'))) {
                return true;
            }
        }

        return false;
    }
}
