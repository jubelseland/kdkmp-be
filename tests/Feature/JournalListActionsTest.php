<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\JournalEntries\Pages\ListJournalEntries;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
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

it('menandai akun ganda di form saldo awal', function (): void {
    $cooperative = Cooperative::create(['village_id' => null, 'slug' => 'kop-ganda', 'name' => 'Kop Ganda', 'type' => CooperativeType::Umum, 'status' => 'active']);
    $account = ChartOfAccount::create([
        'cooperative_id' => $cooperative->id, 'code' => '9-1001', 'name' => 'Kas Uji', 'account_type' => 'asset',
        'normal_balance' => 'debit', 'level' => 1, 'order' => 1, 'is_active' => true, 'is_locked' => false,
    ]);
    Gate::before(fn (): bool => true);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));

    Livewire::test(ListJournalEntries::class)
        ->callAction('create_opening_balance', [
            'opening_balance_date' => '2026-01-01',
            'description' => 'Uji akun ganda',
            'opening_balances' => [
                ['account_id' => $account->id, 'debit_amount' => 1000],
                ['account_id' => $account->id, 'debit_amount' => 2000],
            ],
        ])
        ->assertHasActionErrors(['opening_balances.0.account_id' => 'Akun ini sudah ada di baris lain.']);

    expect(JournalEntry::query()->count())->toBe(0);
});
