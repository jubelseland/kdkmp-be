<?php

namespace App\Http\Middleware;

use App\Support\ApiResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menutup keanggotaan, keuangan, dan kurir sampai nomor HP diverifikasi lewat WhatsApp.
 * Belanja dan profil tetap terbuka. Dipasang setelah auth:sanctum.
 */
class EnsurePhoneIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $isOpen = ! config('auth.phone_verification') || $request->user()?->phone_verified_at;

        return $isOpen ? $next($request) : ApiResponder::failure(
            'Verifikasi nomor HP Anda lewat WhatsApp terlebih dahulu.',
            403,
            null,
            'auth.phone_unverified',
        );
    }
}
