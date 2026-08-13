<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menandai respons dari alias legacy /api (bukan /api/v1) sebagai deprecated.
 */
class LegacyApiDeprecationHeaders
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->is('api/*') && ! $request->is('api/v1/*')) {
            $response->headers->set('Deprecation', 'true');
            $response->headers->set('Link', '</api/v1>; rel="successor-version"');
        }

        return $response;
    }
}
