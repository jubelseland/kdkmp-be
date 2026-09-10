<?php

use Illuminate\Support\Facades\Route;

test('halaman 404 menampilkan teks bantu tetap meski abort menyertakan pesan', function (): void {
    Route::middleware('web')->get('/__pest-404-with-message', fn () => abort(404, 'Pesan ini tidak ditampilkan di UI'));

    $this->get('/__pest-404-with-message')
        ->assertStatus(404)
        ->assertSee('Maaf, kami tidak dapat menemukan halaman yang Anda cari')
        ->assertDontSee('Pesan ini tidak ditampilkan di UI')
        ->assertSee('Halaman tidak ditemukan')
        ->assertSee('404');
});

test('halaman 404 generik menampilkan teks yang sama', function (): void {
    Route::middleware('web')->get('/__pest-404-generic', fn () => abort(404));

    $this->get('/__pest-404-generic')
        ->assertStatus(404)
        ->assertSee('Maaf, kami tidak dapat menemukan halaman yang Anda cari')
        ->assertSee('Halaman tidak ditemukan')
        ->assertSee('404');
});

test('tombol kembali di halaman 404 tidak mengarah ke sw.js', function (): void {
    Route::middleware('web')->get('/__pest-404-swjs', fn () => abort(404));

    $this->withHeader('referer', url('/admin/sw.js'))
        ->get('/__pest-404-swjs')
        ->assertStatus(404)
        ->assertDontSee('sw.js');
});
