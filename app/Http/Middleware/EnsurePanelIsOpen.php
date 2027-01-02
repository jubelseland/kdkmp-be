<?php

namespace App\Http\Middleware;

use App\Support\Brand;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menyembunyikan panel yang ditutup brand aktif, termasuk bagi pengunjung yang belum masuk.
 */
class EnsurePanelIsOpen
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $panel = Filament::getCurrentPanel();

        abort_if($panel !== null && Brand::closesPanel($panel->getId()), 404);

        return $next($request);
    }
}
