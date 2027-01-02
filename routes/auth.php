<?php

use App\Http\Controllers\Auth\VerifyEmailController;
use App\Livewire\Actions\Logout;
use App\Support\Brand;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::middleware('guest')->group(function () {
    // Route login/register generik (dipakai Fortify internal: reset password, dll.)
    Volt::route('login', 'auth.login')
        ->name('login');

    // Branded auth — KDKMP (red theme)
    Volt::route('portal-kdkmp/login', 'auth.login')
        ->name('portal.kdkmp.login');

    // Branded auth — general / conventional cooperatives (purple theme)
    Volt::route('portal-umum/login', 'auth.login')
        ->name('portal.general.login');

    // DIGIKOP bersifat internal: pengurus didaftarkan lewat panel, anggota lewat aplikasi mobile.
    foreach ([
        'register' => 'register',
        'portal-kdkmp/register' => 'portal.kdkmp.register',
        'portal-umum/register' => 'portal.general.register',
    ] as $path => $name) {
        $route = Brand::isDigikop()
            ? Route::redirect($path, '/login')
            : Volt::route($path, 'auth.register');

        $route->name($name);
    }

    Volt::route('forgot-password', 'auth.forgot-password')
        ->name('password.request');

    Volt::route('reset-password/{token}', 'auth.reset-password')
        ->name('password.reset');

});

Route::middleware('auth')->group(function () {
    Volt::route('verify-email', 'auth.verify-email')
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
});

Route::post('logout', Logout::class)
    ->name('logout');
