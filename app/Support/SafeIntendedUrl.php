<?php

namespace App\Support;

final class SafeIntendedUrl
{
    /**
     * Ambil url.intended dari session bila aman; jika tidak, pakai fallback.
     * Mencegah redirect ke aset statis (mis. /admin/sw.js dari service worker).
     */
    public static function take(string $fallback): string
    {
        $intended = session()->pull('url.intended');

        return self::isSafe($intended) ? (string) $intended : $fallback;
    }

    public static function isSafe(?string $url): bool
    {
        if (! filled($url)) {
            return false;
        }

        $parts = parse_url($url);

        if ($parts === false) {
            return false;
        }

        $host = $parts['host'] ?? null;

        if (is_string($host) && $host !== '' && $host !== request()->getHost()) {
            return false;
        }

        $path = $parts['path'] ?? '/';
        $basename = strtolower(basename($path));

        if (in_array($basename, [
            'sw.js',
            'service-worker.js',
            'serviceworker.js',
            'manifest.json',
            'manifest.webmanifest',
            'browserconfig.xml',
            'favicon.ico',
            'robots.txt',
        ], true)) {
            return false;
        }

        if (preg_match('/\.(?:js|css|map|ico|png|jpe?g|gif|svg|webp|woff2?|ttf|eot|txt|xml|json)$/i', $path) === 1) {
            return false;
        }

        if (str_contains($path, '/livewire/')) {
            return false;
        }

        return true;
    }
}
