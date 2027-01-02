<?php

declare(strict_types=1);

namespace App\Support;

use Filament\Support\Colors\Color;

/**
 * Tampilan per server (APP_BRAND). Panel memberi nilai bawaannya sendiri, brand menimpanya.
 */
final class Brand
{
    public static function isDigikop(): bool
    {
        return config('brand.current') === 'digikop';
    }

    /**
     * Folder view milik brand, dicari sebelum resources/views. Null untuk tampilan bawaan.
     */
    public static function viewPath(): ?string
    {
        $path = self::value('views');

        return $path === null ? null : resource_path((string) $path);
    }

    public static function newsImage(): string
    {
        return self::isDigikop()
            ? asset('assets/images/pengukuhan-penyerahan-panji.webp')
            : 'https://images.unsplash.com/photo-1554224155-8d04cb21cd6c?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=75';
    }

    public static function authorImage(): string
    {
        return self::isDigikop()
            ? asset('assets/logos/logo-koperasi.png')
            : 'https://images.unsplash.com/photo-1519244703995-f4e0f30006d5?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80';
    }

    public static function panelLogo(string $default): string
    {
        return asset(self::value('panel_logo') ?? $default);
    }

    /**
     * Logo besar di halaman masuk, daftar, dan halaman error.
     */
    public static function heroLogo(): string
    {
        return asset((string) self::value('hero_logo'));
    }

    public static function heroLogoAlt(): string
    {
        return (string) self::value('hero_logo_alt');
    }

    public static function favicon(): string
    {
        return asset((string) self::value('favicon'));
    }

    /**
     * @param  array<int, string>  $default
     * @return array<int, string>
     */
    public static function primaryColor(array $default): array
    {
        $hex = self::value('primary_color');

        return $hex === null ? $default : Color::hex((string) $hex);
    }

    public static function shellColor(): ?string
    {
        $color = self::value('shell_color');

        return $color === null ? null : (string) $color;
    }

    public static function showsSimkopdesBadge(): bool
    {
        return (bool) self::value('simkopdes_badge');
    }

    /**
     * Panel yang tidak dipakai brand ini tetap terdaftar karena dirujuk kode bersama, tetapi aksesnya ditutup.
     */
    public static function closesPanel(string $panelId): bool
    {
        return in_array($panelId, (array) self::value('closed_panels'), true);
    }

    /**
     * Brand tanpa panel dinas mengelola koperasi, berita, dan data master dari panel ops.
     */
    public static function hasPlatformMenuInOps(): bool
    {
        return (bool) self::value('platform_menu_in_ops');
    }

    /**
     * Brand yang tidak dikenal (salah ketik di .env) jatuh ke tampilan bawaan.
     */
    private static function value(string $key): mixed
    {
        $brands = (array) config('brand.brands');
        $brand = $brands[config('brand.current')] ?? $brands['default'];

        return $brand[$key] ?? null;
    }
}
