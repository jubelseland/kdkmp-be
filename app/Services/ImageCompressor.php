<?php

namespace App\Services;

use Throwable;

class ImageCompressor
{
    private const MAX_DIMENSION = 1920;

    private const QUALITY = 80;

    private const SMALL_ENOUGH_BYTES = 500 * 1024;

    /** Decoding costs about 5 bytes per pixel; anything larger would exhaust the 256M memory_limit. */
    private const MAX_PIXELS = 30_000_000;

    /** Rewriting for a smaller gain only costs image quality, e.g. when the same file is processed twice. */
    private const MIN_SAVING = 0.1;

    /**
     * Shrink a JPEG photo in place. Anything else, including a file that cannot be read, is left untouched.
     */
    public function compress(string $path): bool
    {
        try {
            return $this->shrink($path);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function shrink(string $path): bool
    {
        $info = @getimagesize($path);

        if ($info === false || $info[2] !== IMAGETYPE_JPEG) {
            return false;
        }

        [$width, $height] = $info;
        $originalSize = filesize($path);

        if ($width * $height > self::MAX_PIXELS) {
            return false;
        }

        if (max($width, $height) <= self::MAX_DIMENSION && $originalSize <= self::SMALL_ENOUGH_BYTES) {
            return false;
        }

        // Re-encoding drops EXIF, so the camera rotation has to be applied to the pixels.
        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);

        // Mirrored orientations never come from phone cameras; keep such files as they are.
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            return false;
        }

        $image = @imagecreatefromjpeg($path);

        if ($image === false) {
            return false;
        }

        $ratio = min(1, self::MAX_DIMENSION / max($width, $height));
        $targetWidth = max(1, (int) round($width * $ratio));
        $targetHeight = max(1, (int) round($height * $ratio));

        $resized = imagecreatetruecolor($targetWidth, $targetHeight);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        $degrees = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;

        if ($degrees !== 0) {
            $resized = imagerotate($resized, $degrees, 0);
        }

        ob_start();
        imagejpeg($resized, null, self::QUALITY);
        $compressed = (string) ob_get_clean();

        if ($compressed === '' || strlen($compressed) > $originalSize * (1 - self::MIN_SAVING)) {
            return false;
        }

        return $this->replace($path, $compressed);
    }

    /**
     * Swap the file in one step so an interrupted run never leaves a half written photo behind.
     */
    private function replace(string $path, string $contents): bool
    {
        $temporaryPath = $path.'.'.bin2hex(random_bytes(4)).'.compressing';
        $permissions = fileperms($path) & 0777;
        $modifiedAt = filemtime($path);

        if (file_put_contents($temporaryPath, $contents) !== strlen($contents)) {
            @unlink($temporaryPath);

            return false;
        }

        chmod($temporaryPath, $permissions);
        touch($temporaryPath, $modifiedAt);
        // Windows refuses to rename over a file that is still open; copying over it works there.
        $replaced = @rename($temporaryPath, $path);

        if (! $replaced) {
            $replaced = copy($temporaryPath, $path);
            @unlink($temporaryPath);
        }

        clearstatcache(true, $path);

        return $replaced;
    }
}
