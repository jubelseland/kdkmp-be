<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

/**
 * Versi cache badge navigasi per model. Setiap kali model yang dipantau disimpan, dihapus, atau
 * di-restore, versinya naik sehingga badge langsung dihitung ulang pada render berikutnya
 * (tanpa menunggu TTL habis). Update massal lewat query builder tidak memicu event, jadi
 * badge untuk perubahan semacam itu tetap mengikuti TTL.
 */
class NavigationBadgeCache
{
    /**
     * @var array<class-string<Model>, true>
     */
    protected static array $watchedModels = [];

    /**
     * @param  list<class-string<Model>>  $models
     */
    public static function flushWhenModelsChange(array $models): void
    {
        foreach ($models as $model) {
            static::$watchedModels[$model] = true;

            Event::listen(
                ["eloquent.saved: {$model}", "eloquent.deleted: {$model}", "eloquent.restored: {$model}"],
                fn () => static::flush($model),
            );
        }
    }

    /**
     * @return list<class-string<Model>>
     */
    public static function watchedModels(): array
    {
        return array_keys(static::$watchedModels);
    }

    /**
     * @param  class-string<Model>  $model
     */
    public static function version(string $model): int
    {
        return (int) Cache::memo()->get(static::versionKey($model), 0);
    }

    /**
     * @param  class-string<Model>  $model
     */
    public static function flush(string $model): void
    {
        Cache::memo()->increment(static::versionKey($model));
    }

    protected static function versionKey(string $model): string
    {
        return "nav-badge-version:{$model}";
    }
}
