<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Pos as PosPage;
use App\Models\User;
use App\Services\PosOfflineCatalogBuilder;
use App\Support\PermissionTeam;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Katalog untuk kasir offline. Aturan akses sama dengan Display Kasir; isinya selalu milik
 * koperasi pengguna, tidak pernah dari parameter permintaan.
 */
class PosOfflineCatalogController extends Controller
{
    public function __invoke(Request $request, PosOfflineCatalogBuilder $builder): JsonResponse
    {
        $user = $request->user();

        // Rute ini di luar panel Filament, jadi konteks koperasi untuk izin harus diaktifkan sendiri.
        if ($user instanceof User) {
            PermissionTeam::activate(PermissionTeam::forUser($user));
        }

        abort_unless($user instanceof User && $user->cooperative_id && PosPage::canAccess(), 403);

        $catalog = $builder->build((int) $user->cooperative_id);

        // Klien mengirim versi yang dipegangnya; bila sama, tidak perlu mengunduh ulang isinya.
        if ($request->query('version') === $catalog['version']) {
            return response()->json([
                'unchanged' => true,
                'version' => $catalog['version'],
                'generated_at' => $catalog['generated_at'],
                'csrf' => csrf_token(),
            ])->header('Cache-Control', 'no-store');
        }

        // Token CSRF terbaru ikut dikirim agar antrean offline bisa dikirim dengan halaman yang sudah lama terbuka.
        return response()->json([...$catalog, 'csrf' => csrf_token()])->header('Cache-Control', 'no-store');
    }
}
