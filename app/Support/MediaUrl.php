<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * URL publik untuk object key di bucket S3/MinIO lewat disk s3-proxy (/media/...).
 */
class MediaUrl
{
    public static function fromKey(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk('s3-proxy')->url($path);
    }
}
