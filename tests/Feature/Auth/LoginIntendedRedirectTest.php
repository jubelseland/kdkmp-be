<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\SafeIntendedUrl;
use Filament\Facades\Filament;
use Livewire\Volt\Volt as LivewireVolt;

it('mengabaikan intended url aset seperti sw.js setelah login', function () {
    $user = User::factory()->ops()->approved()->create();
    $panelUrl = Filament::getPanel('ops')->getUrl();

    session(['url.intended' => url('/admin/sw.js')]);

    $response = LivewireVolt::test('auth.login')
        ->set('email', $user->email)
        ->set('password', 'password')
        ->call('login');

    $response
        ->assertHasNoErrors()
        ->assertSet('processing', true)
        ->assertNoRedirect()
        ->assertJs('window.location.assign('.json_encode($panelUrl).')');

    expect(session()->has('url.intended'))->toBeFalse();
});

it('tetap menghormati intended url halaman yang valid', function () {
    $cooperative = Cooperative::query()->create([
        'village_id' => null,
        'name' => 'Koperasi Intended Redirect',
        'slug' => 'koperasi-intended-'.uniqid(),
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $user = User::factory()->approved()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
    ]);

    $intended = url('/admin/'.$cooperative->slug.'/cooperatives');
    session(['url.intended' => $intended]);

    $response = LivewireVolt::test('auth.login')
        ->set('email', $user->email)
        ->set('password', 'password')
        ->call('login');

    $response
        ->assertHasNoErrors()
        ->assertSet('processing', true)
        ->assertNoRedirect()
        ->assertJs('window.location.assign('.json_encode($intended).')');
});

it('menolak intended url yang berupa file statis', function (string $path) {
    expect(SafeIntendedUrl::isSafe(url($path)))->toBeFalse();
})->with([
    '/admin/sw.js',
    '/admin/service-worker.js',
    '/build/assets/app.js',
    '/favicon.ico',
    '/manifest.webmanifest',
]);

it('menerima intended url halaman biasa', function () {
    expect(SafeIntendedUrl::isSafe(url('/admin')))->toBeTrue()
        ->and(SafeIntendedUrl::isSafe(url('/pimpinan')))->toBeTrue()
        ->and(SafeIntendedUrl::isSafe(url('/ops/users')))->toBeTrue();
});
