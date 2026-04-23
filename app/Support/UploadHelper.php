<?php

namespace App\Support;

use Closure;
use Filament\Forms\Components\BaseFileUpload;
use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\UnableToCheckFileExistence;

class UploadHelper
{
    /**
     * Filament FileUpload callback: preview URL via media.show (same-origin /media proxy).
     *
     * @return Closure(BaseFileUpload, string, string|array|null): ?array<string, mixed>
     */
    public static function getUploadedFileUsingMediaRoute(): Closure
    {
        return function (BaseFileUpload $component, string $file, string|array|null $storedFileNames): ?array {
            /** @var FilesystemAdapter $storage */
            $storage = $component->getDisk();
            $shouldFetchFileInformation = $component->shouldFetchFileInformation();

            if ($shouldFetchFileInformation) {
                try {
                    if (! $storage->exists($file)) {
                        return null;
                    }
                } catch (UnableToCheckFileExistence $exception) {
                    return null;
                }
            }

            $url = route('media.show', ['path' => $file]);

            return [
                'name' => ($component->isMultiple() ? ($storedFileNames[$file] ?? null) : $storedFileNames) ?? basename($file),
                'size' => $shouldFetchFileInformation ? $storage->size($file) : 0,
                'type' => $shouldFetchFileInformation ? $storage->mimeType($file) : null,
                'url' => $url,
            ];
        };
    }
}
