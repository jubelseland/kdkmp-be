<?php

namespace App\Http\Middleware;

use App\Support\ApiResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menutup API aplikasi sampai nomor HP diverifikasi lewat WhatsApp. Dipasang setelah auth:sanctum.
 */
class EnsurePhoneIsVerified
{
    /**
     * Yang tetap terbuka: lihat profil, keluar, serta ganti dan verifikasi nomor.
     */
    private const OPEN_PATHS = [
        'api/user',
        'api/v1/user',
        'api/*auth/logout',
        'api/*auth/phone',
        'api/*auth/phone/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $isOpen = ! config('auth.phone_verification')
            || $request->user()?->phone_verified_at
            || $request->is(self::OPEN_PATHS)
            || ($request->isMethodSafe() && $request->is('api/*auth/profile'));

        return $isOpen ? $next($request) : ApiResponder::failure(
            'Verifikasi nomor HP Anda lewat WhatsApp terlebih dahulu.',
            403,
            null,
            'auth.phone_unverified',
        );
    }
}
