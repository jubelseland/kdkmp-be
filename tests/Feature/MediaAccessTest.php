<?php

use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');

    config()->set('filesystems.disks.backups-s3.root', 'database-backups');
    config()->set('backup.backup.name', 'kdkmp');
});

it('tidak pernah mengirim file cadangan lewat /media', function (string $key, string $url): void {
    Storage::disk('s3')->put($key, 'DUMP');

    $this->get($url)->assertNotFound();
})->with([
    'folder backup' => ['database-backups/kdkmp/2026-12-15-03-00-00.zip', '/media/database-backups/kdkmp/2026-12-15-03-00-00.zip'],
    'folder backup, file bukan arsip' => ['database-backups/kdkmp/catatan.txt', '/media/database-backups/kdkmp/catatan.txt'],
    'lewat ..' => ['database-backups/kdkmp/catatan.txt', '/media/products/..%2Fdatabase-backups/kdkmp/catatan.txt'],
    'garis miring ganda' => ['database-backups/kdkmp/catatan.txt', '/media//database-backups//kdkmp/catatan.txt'],
    'backup tanpa root' => ['kdkmp/catatan.txt', '/media/kdkmp/catatan.txt'],
    'arsip di folder lain' => ['lain/dump.zip', '/media/lain/dump.zip'],
    'dump sql' => ['lain/dump.SQL', '/media/lain/dump.SQL'],
]);

it('mengikuti AWS_BACKUP_ROOT yang dikonfigurasi', function (): void {
    config()->set('filesystems.disks.backups-s3.root', '/cadangan/db/');
    Storage::disk('s3')->put('cadangan/db/catatan.txt', 'DUMP');

    $this->get('/media/cadangan/db/catatan.txt')->assertNotFound();
});

it('menampilkan gambar dan PDF langsung di browser', function (string $key, string $content, string $type): void {
    Storage::disk('s3')->put($key, $content);

    $response = $this->get('/media/'.$key)->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith($type)
        ->and($response->headers->get('Content-Disposition'))->toStartWith('inline');
})->with([
    'png' => ['products/images/a.png', "\x89PNG\r\n\x1a\n", 'image/png'],
    'pdf' => ['cooperatives/ad/a.pdf', '%PDF-1.4', 'application/pdf'],
]);

it('tidak pernah menampilkan file berisi skrip secara langsung', function (string $key, string $content, string $type): void {
    Storage::disk('s3')->put($key, $content);

    $response = $this->get('/media/'.$key)->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith($type)
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment');
})->with([
    'html' => ['couriers/ktp/a.html', '<html><script>alert(1)</script></html>', 'application/octet-stream'],
    // Tetap image/svg+xml agar logo SVG lama masih tampil lewat <img>.
    'svg' => ['partners/logos/a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/svg+xml'],
]);
