<?php

use Illuminate\Support\Facades\Route;

test('halaman 403 menampilkan pesan dari abort()', function (): void {
    Route::middleware('web')->get('/__pest-403-custom', fn () => abort(403, 'Pesan khusus pengguna'));

    $this->get('/__pest-403-custom')
        ->assertStatus(403)
        ->assertSee('Pesan khusus pengguna')
        ->assertSee('403');
});

test('halaman 403 menampilkan salinan standar tanpa pesan spesifik', function (): void {
    Route::middleware('web')->get('/__pest-403-generic', fn () => abort(403));

    $this->get('/__pest-403-generic')
        ->assertStatus(403)
        ->assertSee('Akses ditolak')
        ->assertSee('403');
});
