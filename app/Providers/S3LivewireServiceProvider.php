<?php

namespace App\Providers;

use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

/**
 * Register a custom "s3-livewire" filesystem driver that uses the same
 * S3/MinIO backend as the regular "s3" driver but is NOT detected as S3
 * by Livewire's {@see FileUploadConfiguration::isUsingS3()}.
 *
 * Why?  Livewire checks `config('filesystems.disks.{disk}.driver') === 's3'`
 * to decide whether to generate a presigned upload URL (browser → S3 direct).
 * In our Docker Swarm setup, MinIO is only reachable from the internal network,
 * so presigned URLs won't work in the browser.  By naming the driver
 * "s3-livewire" instead of "s3", Livewire falls back to its standard
 * server-side upload route (`/livewire/upload-file`), and then the server
 * writes the file to MinIO via this driver — making it accessible from
 * every replica.
 *
 * @see config/filesystems.php  — "s3-livewire" disk definition
 * @see config/livewire.php     — temporary_file_upload.disk
 */
class S3LivewireServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Storage::extend('s3-livewire', function ($app, array $config) {
            // Delegate to Laravel's built-in S3 driver factory which handles
            // credentials, client instantiation, and adapter creation.
            /** @var FilesystemManager $manager */
            $manager = $app->make('filesystem');

            return $manager->createS3Driver($config);
        });
    }
}
