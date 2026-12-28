<?php

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Blade;

test('every panel polls notifications sparingly and builds avatars locally', function () {
    $panels = Filament::getPanels();

    expect($panels)->toHaveCount(6);

    foreach ($panels as $id => $panel) {
        expect($panel->getDatabaseNotificationsPollingInterval())->toBe('120s', "polling panel {$id}")
            ->and($panel->getDefaultAvatarProvider())->toBe(InitialsAvatarProvider::class, "avatar panel {$id}");
    }
});

test('default avatar is an inline svg with at most two initials', function () {
    $user = new User(['name' => '[SYSTEM] budi santoso wijaya']);

    $url = (new InitialsAvatarProvider)->get($user);

    expect($url)->toStartWith('data:image/svg+xml;base64,');

    $svg = base64_decode(str($url)->after('base64,')->toString());

    expect($svg)->toContain('>SB</text>')
        ->not->toContain('budi')
        ->not->toContain('ui-avatars');
});

test('default avatar escapes markup in names', function () {
    $url = (new InitialsAvatarProvider)->get(new User(['name' => '<script> &']));

    $svg = base64_decode(str($url)->after('base64,')->toString());

    expect(simplexml_load_string($svg))->not->toBeFalse()
        ->and($svg)->not->toContain('<script>');
});

test('topbar simkopdes logo is not lazy loaded', function () {
    expect(Blade::render("@include('filament.topbar.simkopdes-integration')"))
        ->toContain('loading="eager"');
});
