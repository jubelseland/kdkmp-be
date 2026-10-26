<?php

use App\Enums\CooperativeType;
use App\Exports\ChartOfAccountExport;
use App\Filament\Resources\ChartOfAccounts\Pages\ListChartOfAccounts;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Gate::before(fn (): bool => true);
    Schema::disableForeignKeyConstraints();

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Export COA',
        'slug' => 'koperasi-export-coa-'.uniqid(),
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
});

afterEach(function (): void {
    Schema::enableForeignKeyConstraints();
});

function makeCoaForExport(string $code, string $type, string $balance, ?int $cooperativeId): ChartOfAccount
{
    return ChartOfAccount::create([
        'cooperative_id' => $cooperativeId,
        'code' => $code,
        'name' => 'Akun '.$code,
        'account_type' => $type,
        'normal_balance' => $balance,
        'level' => 1,
        'is_active' => true,
    ]);
}

it('mengunduh Excel kode akun dari tombol Export Excel', function (): void {
    Excel::fake();
    $this->travelTo('2026-10-16 08:00:00');

    makeCoaForExport('9101', 'asset', 'debit', $this->cooperative->id);

    Livewire::test(ListChartOfAccounts::class)
        ->callAction('exportExcel')
        ->assertHasNoActionErrors();

    Excel::assertDownloaded(
        'Kode_Akun_2026-10-16_080000.xlsx',
        fn (ChartOfAccountExport $export): bool => $export->collection()->pluck('code')->contains('9101'),
    );
});

it('export mengikuti filter tipe akun yang aktif', function (): void {
    Excel::fake();
    $this->travelTo('2026-10-16 08:00:00');

    makeCoaForExport('9111', 'asset', 'debit', $this->cooperative->id);
    makeCoaForExport('9112', 'liability', 'credit', $this->cooperative->id);

    Livewire::test(ListChartOfAccounts::class)
        ->filterTable('account_type', 'liability')
        ->callAction('exportExcel');

    Excel::assertDownloaded(
        'Kode_Akun_2026-10-16_080000.xlsx',
        function (ChartOfAccountExport $export): bool {
            $codes = $export->collection()->pluck('code');

            return $codes->contains('9112') && ! $codes->contains('9111');
        },
    );
});

it('memetakan baris export dengan label Indonesia', function (): void {
    $account = makeCoaForExport('9121', 'revenue', 'credit', null);

    $export = new ChartOfAccountExport(ChartOfAccount::query()->whereKey($account->id));
    $row = $export->map($export->collection()->first());

    expect($row[1])->toBe('9121')
        ->and($row[3])->toBe('Pendapatan')
        ->and($row[5])->toBe('Kredit')
        ->and($row[9])->toBe('Global')
        ->and($row[10])->toBe('Aktif');
});
