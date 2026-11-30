<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Portal asal pengguna di halaman auth, penentu warna, logo, dan tautan kembali.
 */
final class AuthPortal
{
    public const KDKMP = 'kdkmp';

    public const GENERAL = 'general';

    /**
     * Dibaca dari nama route portal, atau parameter ?portal= untuk halaman bersama
     * seperti lupa kata sandi. String kosong berarti tanpa portal.
     *
     * @return 'kdkmp'|'general'|''
     */
    public static function fromRequest(?Request $request = null): string
    {
        $request ??= request();

        if ($request->routeIs('portal.kdkmp.*')) {
            return self::KDKMP;
        }

        if ($request->routeIs('portal.general.*')) {
            return self::GENERAL;
        }

        $portal = $request->query('portal');

        return in_array($portal, [self::KDKMP, self::GENERAL], true) ? $portal : '';
    }

    /**
     * @param  'kdkmp'|'general'|''  $portal
     */
    public static function loginUrl(string $portal): string
    {
        return route(match ($portal) {
            self::KDKMP => 'portal.kdkmp.login',
            self::GENERAL => 'portal.general.login',
            default => 'login',
        });
    }
}
