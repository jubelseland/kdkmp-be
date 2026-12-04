<?php

namespace App\Livewire\Actions;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class Logout
{
    /**
     * Log the current user out of the application.
     */
    public function __invoke()
    {
        Auth::guard('web')->logout();

        Session::invalidate();
        Session::regenerateToken();

        return redirect(self::homeUrlWithTrailingSlash());
    }

    /**
     * Beranda dengan garis miring di akhir. Pada server dengan subpath, proxy mengalihkan
     * "/kdkmp-cms" ke "http://.../kdkmp-cms/" (skema turun ke http), dan CSP form-action
     * memblokir lompatan itu sehingga logout gagal.
     */
    public static function homeUrlWithTrailingSlash(): string
    {
        return rtrim(route('home'), '/').'/';
    }
}
