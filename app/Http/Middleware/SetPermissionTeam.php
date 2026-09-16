<?php

namespace App\Http\Middleware;

use App\Support\PermissionTeam;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetPermissionTeam
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        PermissionTeam::syncFromFilament();

        return $next($request);
    }
}
