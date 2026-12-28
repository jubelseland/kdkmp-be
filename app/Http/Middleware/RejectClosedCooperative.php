<?php

namespace App\Http\Middleware;

use App\Services\CooperativeReset\CooperativeResetClosure;
use App\Support\ApiResponder;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak permintaan yang menyangkut koperasi yang sedang direset: milik pengguna, tenant panel,
 * atau koperasi yang disebut dalam input (misalnya pendaftaran).
 */
class RejectClosedCooperative
{
    public function __construct(private CooperativeResetClosure $closure) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->is('api/*') ? $request->user('sanctum') : $request->user();

        $cooperativeIds = array_filter([
            $user?->cooperative_id,
            Filament::getTenant()?->getKey(),
            $request->input('cooperative_id'),
        ], 'is_numeric');

        foreach ($cooperativeIds as $cooperativeId) {
            if (! $this->closure->isClosed((int) $cooperativeId)) {
                continue;
            }

            if ($request->is('api/*')) {
                return ApiResponder::failure(CooperativeResetClosure::MESSAGE, 503, null, 'cooperative_maintenance');
            }

            abort(503, CooperativeResetClosure::MESSAGE);
        }

        return $next($request);
    }
}
