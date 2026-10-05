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

test('tombol kembali di halaman 403 tidak mengarah ke sw.js', function (): void {
    Route::middleware('web')->get('/__pest-403-swjs', fn () => abort(403));

    $this->withHeader('referer', url('/admin/sw.js'))
        ->get('/__pest-403-swjs')
        ->assertStatus(403)
        ->assertDontSee('sw.js');
});
