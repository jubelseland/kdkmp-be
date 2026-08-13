<?php

declare(strict_types=1);

use App\Http\Resources\ApiJsonResource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

uses(TestCase::class);

function phpSourceWithoutCommentsAndStrings(string $contents): string
{
    $tokens = token_get_all($contents);
    $source = '';

    foreach ($tokens as $token) {
        if (is_array($token)) {
            [$id, $text] = $token;

            if (in_array($id, [T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                continue;
            }

            $source .= $text;

            continue;
        }

        $source .= $token;
    }

    return $source;
}

it('memastikan Form Request API mewarisi FormRequest dan berakhiran Request', function () {
    $files = File::allFiles(app_path('Http/Requests'));

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $class = 'App\\Http\\Requests\\'.str_replace(
            ['/', '.php'],
            ['\\', ''],
            $file->getRelativePathname(),
        );

        expect(class_exists($class))->toBeTrue("Missing class {$class}");
        expect(is_subclass_of($class, FormRequest::class))->toBeTrue("{$class} must extend FormRequest");
        expect(str_ends_with($class, 'Request'))->toBeTrue("{$class} must end with Request");
    }
});

it('memastikan Resource API mewarisi ApiJsonResource dan berakhiran Resource', function () {
    $files = File::allFiles(app_path('Http/Resources'));

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $relative = $file->getRelativePathname();

        if (str_contains($relative, 'Concerns'.DIRECTORY_SEPARATOR) || str_contains($relative, 'Concerns/')) {
            continue;
        }

        if ($relative === 'ApiJsonResource.php') {
            continue;
        }

        $class = 'App\\Http\\Resources\\'.str_replace(
            ['/', '.php'],
            ['\\', ''],
            $relative,
        );

        expect(class_exists($class))->toBeTrue("Missing class {$class}");
        expect(is_subclass_of($class, ApiJsonResource::class))->toBeTrue("{$class} must extend ApiJsonResource");
        expect(str_ends_with($class, 'Resource'))->toBeTrue("{$class} must end with Resource");
    }
});

it('melarang validasi inline di controller API', function () {
    $files = File::allFiles(app_path('Http/Controllers/Api'));

    foreach ($files as $file) {
        $source = phpSourceWithoutCommentsAndStrings($file->getContents());

        expect($source)
            ->not->toMatch('/\$request\s*->\s*validate\s*\(/')
            ->not->toMatch('/Validator\s*::\s*make\s*\(/')
            ->not->toMatch('/validateWithBag\s*\(/');
    }
});

it('melarang whenLoaded/when array literal tanpa Closure di Resource', function () {
    $files = File::allFiles(app_path('Http/Resources'));

    foreach ($files as $file) {
        $source = phpSourceWithoutCommentsAndStrings($file->getContents());

        expect($source)
            ->not->toMatch('/whenLoaded\s*\([^,]+,\s*\[/')
            ->not->toMatch('/->when\s*\([^,]+,\s*\[/');
    }
});
