<?php

namespace App\Http\Controllers;

use App\Models\Courier;
use App\Models\MemberDocument;
use App\Models\User;
use App\Support\UploadHelper;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FilesystemException;
use League\Flysystem\WhitespacePathNormalizer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    private const IDENTITY_FOLDERS = ['members/documents/', 'couriers/ktp/'];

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

        // Dokumen identitas hanya untuk pemilik dan pengurus koperasinya; selain itu dianggap tidak ada.
        $isPrivate = Str::startsWith($path, self::IDENTITY_FOLDERS);

        abort_if($isPrivate && ! $this->canViewIdentityDocument($path), 404);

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
                'Cache-Control' => $isPrivate ? 'private, no-store' : 'public, max-age=86400',
            ]
        );
    }

    /**
     * Panel memakai sesi login, aplikasi memakai token Bearer; guard sanctum menerima keduanya.
     */
    private function canViewIdentityDocument(string $path): bool
    {
        /** @var User|null $user */
        $user = request()->user('sanctum');

        if (! $user) {
            return false;
        }

        $owner = str_starts_with($path, 'couriers/ktp/')
            ? Courier::withoutGlobalScopes()->where('ktp', $path)->first()
            : MemberDocument::query()->where('file_path', $path)->first()?->member()->withoutGlobalScopes()->first();

        if (! $owner) {
            return false;
        }

        return (int) $owner->user_id === (int) $user->id
            || ($user->status === User::STATUS_APPROVED && $user->managesCooperative((int) $owner->cooperative_id));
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
