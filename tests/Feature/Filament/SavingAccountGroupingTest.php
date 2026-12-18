<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\SavingAccounts\Pages\ListSavingAccounts;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-grup-'.uniqid(),
        'name' => 'Koperasi Grup',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $types = collect(['Simpanan Pokok', 'Simpanan Wajib'])->map(fn (string $name): SavingType => SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => $name,
        'code' => $name,
        'minimum_amount' => 10000,
        'is_active' => true,
    ]));
    $this->types = $types;

    // Nama kembar supaya grup terbukti memakai anggota, bukan nama.
    $this->accounts = collect(['M-GRUP-1' => 'Budi Kembar', 'M-GRUP-2' => 'Budi Kembar', 'M-GRUP-3' => 'Citra Lain'])
        ->flatMap(function (string $name, string $number) use ($cooperative, $types) {
            $member = Member::create([
                'cooperative_id' => $cooperative->id,
                'full_name' => $name,
                'member_number' => $number,
                'membership_status' => 'active',
                'phone' => '08123456789'.substr($number, -1),
            ]);

            return $types->map(fn (SavingType $type): SavingAccount => SavingAccount::updateOrCreate(
                ['member_id' => $member->id, 'saving_type_id' => $type->id],
                ['cooperative_id' => $cooperative->id, 'account_number' => $number.'-'.$type->id, 'balance' => 15000, 'total_deposits' => 15000, 'total_withdrawals' => 0],
            ));
        });

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Gate::before(fn (): bool => true);
});

it('mengelompokkan rekening per anggota dengan total saldonya', function (): void {
    Livewire::test(ListSavingAccounts::class)
        ->assertCanSeeTableRecords($this->accounts)
        ->assertSee(['Budi Kembar — M-GRUP-1', 'Budi Kembar — M-GRUP-2', 'Citra Lain — M-GRUP-3', 'Rp 30.000'])
        ->assertTableColumnHidden('member.full_name');
});

it('tidak mengelompokkan tab per jenis simpanan', function (): void {
    Livewire::test(ListSavingAccounts::class)
        ->set('activeTab', 'type_'.$this->types->first()->id)
        ->assertTableColumnVisible('member.full_name')
        ->assertDontSee('Budi Kembar — M-GRUP-1');
});

it('tetap bisa mencari nama dan nomor anggota di tampilan berkelompok', function (string $term): void {
    Livewire::test(ListSavingAccounts::class)
        ->searchTable($term)
        ->assertCanSeeTableRecords($this->accounts->filter(fn (SavingAccount $account) => str_starts_with($account->account_number, 'M-GRUP-3')))
        ->assertCanNotSeeTableRecords($this->accounts->filter(fn (SavingAccount $account) => str_starts_with($account->account_number, 'M-GRUP-1')));
})->with(['Citra', 'M-GRUP-3']);
