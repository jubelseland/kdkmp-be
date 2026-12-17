<?php

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');

    Route::post('/_test/upload', fn (Request $request) => [
        'path' => $request->file('packages.0.photo')->store('uploads', 's3'),
    ]);
});

/**
 * Upload a file the way the nested package drop-off form does and return what was stored.
 */
function storedUpload(UploadedFile $file): string
{
    $path = test()->post('/_test/upload', ['packages' => [['photo' => $file]]])
        ->assertOk()
        ->json('path');

    return Storage::disk('s3')->get($path);
}

/**
 * A JPEG that carries an EXIF orientation tag, like photos taken with a phone held upright.
 */
function jpegWithOrientation(int $width, int $height, int $orientation): UploadedFile
{
    ob_start();
    imagejpeg(imagecreatetruecolor($width, $height), null, 100);
    $jpeg = ob_get_clean();

    $tiff = "II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
    $exif = "Exif\0\0".$tiff;

    return UploadedFile::fake()->createWithContent(
        'portrait.jpg',
        substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2),
    );
}

it('downsizes a large photo to at most 1920 pixels on its longest side', function () {
    $stored = storedUpload(UploadedFile::fake()->image('meter.jpg', 4000, 3000));

    expect(array_slice(getimagesizefromstring($stored), 0, 2))->toBe([1920, 1440]);
});

it('keeps a phone photo upright after dropping its EXIF data', function () {
    $stored = storedUpload(jpegWithOrientation(2400, 1200, 6));

    expect(array_slice(getimagesizefromstring($stored), 0, 2))->toBe([960, 1920]);
});

it('stores the original bytes when the file is not a large JPEG', function (Closure $makeFile) {
    $file = $makeFile();
    $original = $file->getContent();

    expect(storedUpload($file))->toBe($original);
})->with([
    'a large PNG logo' => [fn () => UploadedFile::fake()->image('logo.png', 3000, 3000)],
    'a small JPEG' => [fn () => UploadedFile::fake()->image('thumb.jpg', 800, 600)],
    'a broken JPEG' => [fn () => UploadedFile::fake()->createWithContent('broken.jpg', 'not an image')],
]);
