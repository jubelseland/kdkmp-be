<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');
});

function storePhoto(string $path, int $width = 4000, int $height = 3000): string
{
    $contents = UploadedFile::fake()->image(basename($path), $width, $height)->getContent();
    Storage::disk('s3')->put($path, $contents);

    return $contents;
}

function photoWidth(string $path): int
{
    return getimagesizefromstring(Storage::disk('s3')->get($path))[0];
}

it('downsizes stored photos in place and leaves other files alone', function () {
    storePhoto('members/profile_photos/old.jpg');
    $logo = storePhoto('branding/logo.png', 3000, 3000);

    $this->artisan('photos:compress-old')
        ->expectsOutputToContain('1 foto diperkecil')
        ->assertSuccessful();

    expect(photoWidth('members/profile_photos/old.jpg'))->toBe(1920)
        ->and(Storage::disk('s3')->get('branding/logo.png'))->toBe($logo)
        ->and(Storage::disk('s3')->allFiles('members/profile_photos'))->toBe(['members/profile_photos/old.jpg']);
});

it('changes nothing on a dry run', function () {
    $original = storePhoto('members/profile_photos/old.jpg');

    $this->artisan('photos:compress-old', ['--dry-run' => true])->assertSuccessful();

    expect(Storage::disk('s3')->get('members/profile_photos/old.jpg'))->toBe($original);
});

it('only touches the given directory and stops at the limit', function () {
    storePhoto('members/profile_photos/a.jpg');
    storePhoto('members/profile_photos/b.jpg');
    storePhoto('prescriptions/c.jpg');

    $this->artisan('photos:compress-old', ['directory' => 'members/profile_photos', '--limit' => 1])->assertSuccessful();

    expect([photoWidth('members/profile_photos/a.jpg'), photoWidth('members/profile_photos/b.jpg'), photoWidth('prescriptions/c.jpg')])
        ->toBe([1920, 4000, 4000]);
});

it('refuses to run while another run holds the lock', function () {
    $original = storePhoto('members/profile_photos/old.jpg');
    $lock = fopen(storage_path('framework/cache/photos-compress-old.lock'), 'c');
    flock($lock, LOCK_EX);

    try {
        $this->artisan('photos:compress-old')->assertFailed();
    } finally {
        fclose($lock);
    }

    expect(Storage::disk('s3')->get('members/profile_photos/old.jpg'))->toBe($original);
});
