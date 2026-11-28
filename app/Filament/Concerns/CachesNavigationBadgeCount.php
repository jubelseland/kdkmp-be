<?php

namespace App\Filament\Concerns;

use App\Support\NavigationBadgeCache;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Badge navigasi dirender di setiap halaman panel (termasuk navigasi SPA), jadi query COUNT-nya
 * di-cache singkat per resource, panel, tenant, dan user. Badge dan tooltip yang menghitung
 * hal yang sama memakai satu nilai cache, sehingga query cukup dijalankan sekali.
 *
 * Model resource harus didaftarkan di NavigationBadgeCache::flushWhenModelsChange()
 * (AppServiceProvider) agar badge langsung diperbarui setelah data berubah.
 */
trait CachesNavigationBadgeCount
{
    /**
     * Lama (detik) hasil hitungan badge dipakai ulang sebelum dihitung lagi.
     */
    protected static function navigationBadgeCacheSeconds(): int
    {
        return 30;
    }

    /**
     * @param  Closure(): Builder  $query
     */
    protected static function cachedNavigationBadgeCount(Closure $query, string $key = 'badge'): int
    {
        return (int) Cache::memo()->remember(
            static::navigationBadgeCacheKey($key),
            static::navigationBadgeCacheSeconds(),
            fn (): int => $query()->count(),
        );
    }

    protected static function navigationBadgeCacheKey(string $key): string
    {
        return implode(':', [
            'nav-badge',
            static::class,
            $key,
            'v'.NavigationBadgeCache::version(static::getModel()),
            Filament::getCurrentPanel()?->getId() ?? 'none',
            Filament::getTenant()?->getKey() ?? 'none',
            Auth::id() ?? 'guest',
        ]);
    }
}
