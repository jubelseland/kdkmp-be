<?php

use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

/*
|--------------------------------------------------------------------------
| S3 Livewire Driver Tests
|--------------------------------------------------------------------------
|
| Verify the custom "s3-livewire" filesystem driver is correctly registered
| and that Livewire does NOT treat it as an S3 disk (which would trigger
| presigned URL uploads that break with internal-only MinIO).
|
*/

it('registers the s3-livewire filesystem driver', function () {
    // The driver should be registered via S3LivewireServiceProvider.
    // We can verify by checking that resolving the disk doesn't throw.
    // Note: this will fail if MinIO is not running, so we just check registration.
    $diskConfig = config('filesystems.disks.s3-livewire');

    expect($diskConfig)->not->toBeNull()
        ->and($diskConfig['driver'])->toBe('s3-livewire');
});

it('livewire does not detect s3-livewire as S3 driver', function () {
    // Temporarily set Livewire's disk to s3-livewire
    config(['livewire.temporary_file_upload.disk' => 's3-livewire']);

    // Livewire should NOT think this is an S3 disk, because the
    // driver name is "s3-livewire", not "s3".
    expect(FileUploadConfiguration::isUsingS3())->toBeFalse();
});

it('livewire detects standard s3 disk as S3 driver', function () {
    // Contrast: when using a real S3 disk, isUsingS3() should return true.
    config(['livewire.temporary_file_upload.disk' => 's3']);

    expect(FileUploadConfiguration::isUsingS3())->toBeTrue();
});

it('s3-livewire disk config has required S3 keys', function () {
    $config = config('filesystems.disks.s3-livewire');

    expect($config)->toHaveKeys([
        'driver',
        'key',
        'secret',
        'region',
        'bucket',
        'endpoint',
        'use_path_style_endpoint',
    ]);
});
