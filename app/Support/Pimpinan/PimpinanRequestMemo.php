<?php

declare(strict_types=1);

namespace App\Support\Pimpinan;

/**
 * Memo request-scoped untuk agregasi portal pimpinan.
 * Mencegah N widget memanggil service berat dengan argumen yang sama.
 */
final class PimpinanRequestMemo
{
    /**
     * @var array<string, mixed>
     */
    private array $values = [];

    public static function remember(string $key, callable $callback): mixed
    {
        /** @var self $memo */
        $memo = app()->bound(self::class)
            ? app(self::class)
            : tap(new self, static fn (self $instance): mixed => app()->instance(self::class, $instance));

        if (! array_key_exists($key, $memo->values)) {
            $memo->values[$key] = $callback();
        }

        return $memo->values[$key];
    }
}
