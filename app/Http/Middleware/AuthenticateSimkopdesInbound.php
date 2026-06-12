<?php

namespace App\Http\Middleware;

use App\Services\Simkopdes\SimkopdesInboundAuthService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateSimkopdesInbound
{
    public function __construct(
        private readonly SimkopdesInboundAuthService $inboundAuth,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) $request->header('Authorization', '');
        if (! str_starts_with($header, 'Bearer ')) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $token = trim(substr($header, 7));

        if (! $this->inboundAuth->tokenIsValid($token)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        return $next($request);
    }
}
