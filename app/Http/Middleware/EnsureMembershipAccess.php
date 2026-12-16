<?php

namespace App\Http\Middleware;

use App\Support\ApiResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi layanan khusus anggota menurut status keanggotaan. Dipasang setelah member.exists.
 *
 * Membaca data: anggota aktif, ditangguhkan, atau sudah keluar.
 * Mengubah data: anggota aktif; yang ditangguhkan hanya pada rute pembayaran kewajiban.
 */
class EnsureMembershipAccess
{
    /**
     * Pembayaran kewajiban yang tetap boleh dilakukan anggota yang ditangguhkan.
     */
    private const OBLIGATION_PATHS = [
        'api/*savings/obligations/pay',
        'api/*loans/*/payments',
        'api/*program-accounts/*/transactions/deposit',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $status = $request->attributes->get('member')?->membership_status;

        $isAllowed = $status === 'active'
            || ($request->isMethodSafe() && in_array($status, ['suspended', 'resigned'], true))
            || ($status === 'suspended' && $request->is(self::OBLIGATION_PATHS));

        if ($isAllowed) {
            return $next($request);
        }

        return $status === 'suspended'
            ? ApiResponder::failure(
                'Keanggotaan Anda sedang ditangguhkan. Hanya pembayaran kewajiban yang dapat dilakukan.',
                403,
                null,
                'member.suspended',
            )
            : ApiResponder::failure(
                'Layanan ini hanya untuk anggota aktif.',
                403,
                null,
                'member.not_active',
            );
    }
}
