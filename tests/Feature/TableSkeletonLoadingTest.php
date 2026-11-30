<?php

use App\Filament\Pimpinan\Pages\KkpkkOverview;
use App\Filament\Resources\Users\Pages\ListUsers;
use Filament\Facades\Filament;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use MortalKiller\FilamentSkeletonLoading\SkeletonLoadingPlugin;

dataset('panels', ['admin', 'koperasi', 'ops', 'pimpinan', 'superadmin', 'superadmin-umum']);

/**
 * Hanya plugin skeleton yang di-boot: plugin lain (mis. Breezy di panel ber-tenant) butuh route aktif.
 */
function tableOnSkeletonPanel(string $panelId, HasTable $livewire): Table
{
    $panel = Filament::getPanel($panelId);

    Filament::setCurrentPanel($panel);
    $panel->getPlugin(SkeletonLoadingPlugin::ID)->boot($panel);

    return Table::make($livewire);
}

it('menunda tabel halaman daftar dan memakai skeleton saat update', function (string $panelId): void {
    $table = tableOnSkeletonPanel($panelId, app(ListUsers::class));

    expect($table->isLoadingDeferred())->toBeTrue()
        ->and($table->hasLoadingSkeleton())->toBeTrue();
})->with('panels');

it('tidak menunda tabel di luar halaman daftar, tetapi tetap memakai skeleton saat update', function (string $panelId): void {
    $table = tableOnSkeletonPanel($panelId, app(KkpkkOverview::class));

    expect($table->isLoadingDeferred())->toBeFalse()
        ->and($table->hasLoadingSkeleton())->toBeTrue();
})->with('panels');
