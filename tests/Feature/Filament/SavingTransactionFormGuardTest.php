<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\SavingAccounts\Pages\EditSavingAccount;
use App\Filament\Resources\SavingAccounts\RelationManagers\SavingTransactionsRelationManager;
use App\Filament\Resources\SavingTransactions\Pages\CreateSavingTransaction;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-form-'.uniqid(),
        'name' => 'Koperasi Form',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Form',
        'member_number' => 'M-FORM-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $method = fn (string $name, bool $active): PaymentMethod => PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => $name,
        'type' => 'cash',
        'is_active' => $active,
    ]);
    $this->activeMethod = $method('Tunai', true);
    $this->inactiveMethod = $method('Lama', false);
    $this->creditMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Kredit Anggota Uji',
        'type' => PaymentMethod::TYPE_MEMBER_CREDIT,
        'is_active' => true,
    ]);

    $type = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK',
        'minimum_amount' => 50000,
        'is_withdrawable' => true,
        'is_active' => true,
    ]);
    $this->account = SavingAccount::updateOrCreate(
        ['member_id' => $member->id, 'saving_type_id' => $type->id],
        ['cooperative_id' => $cooperative->id, 'account_number' => 'ACC-FORM', 'balance' => 100000, 'total_deposits' => 100000, 'total_withdrawals' => 0],
    );

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    // Di aplikasi, tenancy Filament yang mengisi koperasi.
    SavingTransaction::creating(fn (SavingTransaction $transaction) => $transaction->cooperative_id ??= $cooperative->id);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Gate::before(fn (): bool => true);

    $this->data = fn (array $overrides = []): array => [
        'transaction_type' => 'pokok',
        'saving_account_id' => $this->account->id,
        'transaction_date' => now()->toDateString(),
        'amount' => 50000,
        'payment_method_id' => $this->activeMethod->id,
        ...$overrides,
    ];
});

dataset('salah', [
    'di bawah minimum' => [['amount' => 20000], 'amount'],
    'tarik melebihi saldo' => [['transaction_type' => 'penarikan', 'amount' => 200000], 'amount'],
    'metode nonaktif' => [['payment_method_id' => 'nonaktif'], 'payment_method_id'],
    'metode kredit anggota' => [['payment_method_id' => 'kredit'], 'payment_method_id'],
]);

it('menolak input salah di halaman tambah transaksi', function (array $overrides, string $field): void {
    if (($overrides['payment_method_id'] ?? null) === 'nonaktif') {
        $overrides['payment_method_id'] = $this->inactiveMethod->id;
    }

    if (($overrides['payment_method_id'] ?? null) === 'kredit') {
        $overrides['payment_method_id'] = $this->creditMethod->id;
    }

    Livewire::test(CreateSavingTransaction::class)
        ->fillForm(($this->data)($overrides))
        ->call('create')
        ->assertHasFormErrors([$field]);

    expect(SavingTransaction::count())->toBe(0);
})->with('salah');

it('menolak input salah dari detail rekening', function (array $overrides, string $field): void {
    if (($overrides['payment_method_id'] ?? null) === 'nonaktif') {
        $overrides['payment_method_id'] = $this->inactiveMethod->id;
    }

    if (($overrides['payment_method_id'] ?? null) === 'kredit') {
        $overrides['payment_method_id'] = $this->creditMethod->id;
    }

    Livewire::test(SavingTransactionsRelationManager::class, ['ownerRecord' => $this->account, 'pageClass' => EditSavingAccount::class])
        ->callAction(TestAction::make('create')->table(), ($this->data)($overrides))
        ->assertHasFormErrors([$field]);

    expect(SavingTransaction::count())->toBe(0);
})->with([
    'jenis tidak sesuai rekening' => [['transaction_type' => 'wajib'], 'transaction_type'],
    'di bawah minimum' => [['amount' => 20000], 'amount'],
    'tarik melebihi saldo' => [['transaction_type' => 'penarikan', 'amount' => 200000], 'amount'],
    'metode nonaktif' => [['payment_method_id' => 'nonaktif'], 'payment_method_id'],
    'metode kredit anggota' => [['payment_method_id' => 'kredit'], 'payment_method_id'],
]);

it('tetap menerima setoran yang benar dari kedua formulir', function (): void {
    Livewire::test(CreateSavingTransaction::class)
        ->fillForm(($this->data)())
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(SavingTransactionsRelationManager::class, ['ownerRecord' => $this->account, 'pageClass' => EditSavingAccount::class])
        ->callAction(TestAction::make('create')->table(), ($this->data)())
        ->assertHasNoFormErrors();

    expect(SavingTransaction::count())->toBe(2);
});

it('menampilkan nama jenis simpanan di halaman ubah rekening', function (): void {
    Livewire::test(EditSavingAccount::class, ['record' => $this->account->id])
        ->assertSee('Simpanan Pokok')
        ->assertDontSee('sudah memiliki rekening untuk semua jenis');
});
