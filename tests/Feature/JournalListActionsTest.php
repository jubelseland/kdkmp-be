<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\JournalEntries\Pages\ListJournalEntries;
use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('menampilkan tombol jurnal dengan istilah Indonesia dan warna netral', function (): void {
    $cooperative = Cooperative::create(['village_id' => null, 'slug' => 'kop-jurnal', 'name' => 'Kop Jurnal', 'type' => CooperativeType::Umum, 'status' => 'active']);
    Gate::before(fn (): bool => true);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));

    Livewire::test(ListJournalEntries::class)
        ->assertActionHasLabel('generate_closing_entries', 'Buat Jurnal Penutup')
        ->assertActionHasLabel('lock_period', 'Kunci Periode')
        ->assertActionHasColor('lock_period', 'danger')
        ->assertActionHasLabel('unlock_period', 'Buka Kunci Periode')
        ->assertActionHasLabel('create_opening_balance', 'Saldo Awal (Migrasi)')
        ->assertActionHasColor('export_excel', 'gray')
        ->mountAction('lock_period')
        ->assertMountedActionModalSee('Belum ada periode yang dikunci.');
});
