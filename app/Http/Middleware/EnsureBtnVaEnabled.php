<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBtnVaEnabled
{
    /**
     * Endpoint VA BTN dianggap tidak ada selama integrasinya dimatikan.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('services.btn.va_enabled'), 404);

        return $next($request);
    }
}
