<?php

use App\Enums\CooperativeType;
use App\Filament\Ops\Pages\SimkopdesIntegratedCooperatives;
use App\Filament\Ops\Resources\SimkopdesOutboxes\Pages\ListSimkopdesOutboxes;
use App\Models\Cooperative;
use App\Models\SimkopdesOutbox;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ops'));
    Filament::bootCurrentPanel();
    $this->actingAs(User::factory()->create(['cooperative_id' => null]));
});

it('menunda tabel halaman daftar dan menampilkan skeleton sebelum datanya dimuat', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-skeleton-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Skeleton Test',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    SimkopdesOutbox::query()->create([
        'endpoint' => '/api/technology-provider-member/sync-cooperative',
        'http_method' => 'POST',
        'related_type' => Cooperative::class,
        'related_id' => $cooperative->id,
        'payload_json' => [],
        'status' => 'pending',
        'attempts' => 0,
    ]);

    $component = Livewire::test(ListSimkopdesOutboxes::class);
    $table = $component->instance()->getTable();

    expect($table->isLoadingDeferred())->toBeTrue()
        ->and($table->hasLoadingSkeleton())->toBeTrue();

    $component->assertDontSee('Koperasi Skeleton Test')
        ->loadTable()
        ->assertSee('Koperasi Skeleton Test');
});

it('tidak menunda tabel di luar halaman daftar, tetapi tetap memakai skeleton saat update', function (): void {
    config(['simkopdes.enabled' => true]);

    $table = Livewire::test(SimkopdesIntegratedCooperatives::class)->instance()->getTable();

    expect($table->isLoadingDeferred())->toBeFalse()
        ->and($table->hasLoadingSkeleton())->toBeTrue();
});
