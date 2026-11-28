<?php

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Districts\DistrictResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Filament\Resources\ProductCategories\ProductCategoryResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Provinces\ProvinceResource;
use App\Filament\Resources\Regencies\RegencyResource;
use App\Filament\Resources\Villages\VillageResource;
use App\Models\Article;
use App\Models\User;
use App\Support\NavigationBadgeCache;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * @return list<class-string>
 */
function filamentClassesMatching(string $needle): array
{
    return collect(File::allFiles(app_path('Filament')))
        ->filter(fn (SplFileInfo $file): bool => str_ends_with($file->getFilename(), '.php')
            && str_contains(File::get($file->getPathname()), $needle))
        ->map(fn (SplFileInfo $file): string => 'App\\Filament\\'.str_replace(
            ['/', '.php'],
            ['\\', ''],
            $file->getRelativePathname(),
        ))
        ->filter(fn (string $class): bool => class_exists($class))
        ->values()
        ->all();
}

function createDraftArticle(User $author, string $title): Article
{
    return Article::create([
        'author_id' => $author->id,
        'title' => $title,
        'content' => 'Isi artikel',
        'category' => 'Edukasi',
        'is_published' => false,
    ]);
}

test('dashboard widgets do not poll the server by default', function () {
    $pollingWidgets = collect(filamentClassesMatching('extends'))
        ->filter(fn (string $class): bool => is_subclass_of($class, Widget::class)
            && ! (new ReflectionClass($class))->isAbstract()
            && array_key_exists('pollingInterval', (new ReflectionClass($class))->getDefaultProperties()))
        ->reject(fn (string $class): bool => (new ReflectionClass($class))->getDefaultProperties()['pollingInterval'] === null)
        ->values()
        ->all();

    expect($pollingWidgets)->toBe([]);
});

test('every cached navigation badge model refreshes when its data changes', function () {
    $resources = filamentClassesMatching('use CachesNavigationBadgeCount;');

    expect($resources)->not->toBeEmpty();

    $unwatched = collect($resources)
        ->filter(fn (string $resource): bool => in_array(CachesNavigationBadgeCount::class, class_uses_recursive($resource), true))
        ->reject(fn (string $resource): bool => in_array($resource::getModel(), NavigationBadgeCache::watchedModels(), true))
        ->values()
        ->all();

    expect($unwatched)->toBe([]);
});

test('reference data resources no longer count every row for a badge', function (string $resource) {
    expect($resource::getNavigationBadge())->toBeNull();
})->with([
    DistrictResource::class,
    OrderResource::class,
    PosTransactionResource::class,
    ProductCategoryResource::class,
    ProductResource::class,
    ProvinceResource::class,
    RegencyResource::class,
    VillageResource::class,
]);

test('badge and tooltip share one cached count query', function () {
    $author = User::factory()->create();
    createDraftArticle($author, 'Draft pertama');
    createDraftArticle($author, 'Draft kedua');

    DB::enableQueryLog();

    expect(ArticleResource::getNavigationBadge())->toBe('2')
        ->and(ArticleResource::getNavigationBadgeTooltip())->toBe('2 artikel draft')
        ->and(ArticleResource::getNavigationBadge())->toBe('2');

    $countQueries = collect(DB::getQueryLog())
        ->filter(fn (array $query): bool => str_contains(strtolower($query['query']), 'count(*)'))
        ->count();

    expect($countQueries)->toBe(1);
});

test('badge refreshes immediately after the counted model changes', function () {
    $author = User::factory()->create();
    $draft = createDraftArticle($author, 'Draft pertama');

    expect(ArticleResource::getNavigationBadge())->toBe('1');

    createDraftArticle($author, 'Draft kedua');

    expect(ArticleResource::getNavigationBadge())->toBe('2');

    $draft->update(['is_published' => true, 'published_at' => now()]);

    expect(ArticleResource::getNavigationBadge())->toBe('1');

    Article::query()->update(['is_published' => true]);

    expect(ArticleResource::getNavigationBadge())->toBe('1');
});
