<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Menu teknis platform: hanya operator platform yang memakainya, jadi letaknya di panel Ops.
 *
 * @return array<string, string>
 */
function technicalMenuRoutes(): array
{
    return [
        'Panduan Onboarding' => 'resources.onboarding-flows.index',
        'Kondisi onboarding' => 'resources.onboarding-conditions.index',
        'Pembayaran Perlu Ditinjau' => 'resources.payment-reviews.index',
        'Rekonsiliasi VA BTN' => 'resources.payment-reconciliations.index',
        'Pemetaan Laporan Keuangan SIMKOPDES' => 'resources.simkopdes-financial-accounts.index',
        'Antrian SIMKOPDES' => 'resources.simkopdes-outboxes.index',
        'Koperasi Terintegrasi SIMKOPDES' => 'pages.simkopdes-integrated-cooperatives',
    ];
}

it('menaruh menu teknis di panel ops, tidak di panel dinas', function (string $route) {
    expect(Route::has("filament.ops.{$route}"))->toBeTrue()
        ->and(Route::has("filament.superadmin.{$route}"))->toBeFalse()
        ->and(Route::has("filament.superadmin-umum.{$route}"))->toBeFalse();
})->with(technicalMenuRoutes());

it('menolak staf dinas membuka menu teknis di panel ops', function () {
    $this->actingAs(User::factory()->dinas()->create())
        ->get(route('filament.ops.resources.payment-reviews.index'))
        ->assertForbidden();
});
