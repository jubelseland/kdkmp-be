<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\ApiResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMemberExists
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return ApiResponder::failure('User tidak terautentikasi', 401, null, 'unauthenticated');
        }

        $member = $user->member;

        if (! $member) {
            return ApiResponder::failure(
                'Data anggota tidak ditemukan. Silakan lengkapi data anggota terlebih dahulu.',
                404,
                null,
                'member_not_found',
            );
        }

        $request->attributes->set('member', $member);

        return $next($request);
    }
}
