<?php

namespace App\Http\Middleware;

use App\Support\ApiResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Belanja terbuka untuk semua akun yang terdaftar di sebuah koperasi.
 * Atribut "member" hanya diisi untuk anggota aktif, sebagai penentu harga anggota.
 */
class EnsureShopper
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user->shoppingCooperativeId()) {
            return ApiResponder::failure(
                'Akun Anda belum terhubung ke koperasi.',
                403,
                null,
                'shopper.no_cooperative',
            );
        }

        $request->attributes->set('member', $user->buyingMember());

        return $next($request);
    }
}
