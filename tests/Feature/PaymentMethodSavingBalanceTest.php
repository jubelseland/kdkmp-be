<?php

use App\Enums\CooperativeType;
use App\Enums\SavingBalanceScope;
use App\Filament\Resources\PaymentMethods\Pages\ListPaymentMethods;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\User;
use App\Repositories\PaymentMethodRepository;
use App\Services\MemberCreditService;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Saldo',
        'slug' => 'koperasi-saldo-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
});

function savingBalanceMethod(?SavingBalanceScope $scope, array $overrides = []): PaymentMethod
{
    return PaymentMethod::create(array_merge([
        'cooperative_id' => test()->cooperative->id,
        'name' => 'Saldo Simpanan',
        'type' => PaymentMethod::TYPE_SAVING_BALANCE,
        'is_active' => true,
        'requires_proof' => false,
        'saving_balance_scope' => $scope,
    ], $overrides));
}

function savingTypeFor(Cooperative $cooperative, string $name, array $overrides = []): SavingType
{
    return SavingType::create(array_merge([
        'cooperative_id' => $cooperative->id,
        'name' => $name,
        'code' => strtoupper(str_replace(' ', '-', $name)).'-'.uniqid(),
        'minimum_amount' => 0,
        'is_mandatory' => false,
        'is_withdrawable' => true,
        'is_active' => true,
    ], $overrides));
}

it('cakupan sukarela hanya mengizinkan simpanan sukarela yang bisa ditarik', function () {
    $method = savingBalanceMethod(SavingBalanceScope::Voluntary);

    expect($method->allowsSavingType(savingTypeFor($this->cooperative, 'Simpanan Sukarela')))->toBeTrue()
        ->and($method->allowsSavingType(savingTypeFor($this->cooperative, 'Simpanan Berjangka')))->toBeFalse()
        ->and($method->allowsSavingType(savingTypeFor($this->cooperative, 'Sukarela Terkunci', ['is_withdrawable' => false])))->toBeFalse();
});

it('cakupan semua yang bisa ditarik mengizinkan jenis tidak wajib yang bisa ditarik', function () {
    $method = savingBalanceMethod(SavingBalanceScope::Withdrawable);

    expect($method->allowsSavingType(savingTypeFor($this->cooperative, 'Simpanan Berjangka')))->toBeTrue()
        ->and($method->allowsSavingType(savingTypeFor($this->cooperative, 'Simpanan Sukarela')))->toBeTrue()
        ->and($method->allowsSavingType(savingTypeFor($this->cooperative, 'Tak Bisa Ditarik', ['is_withdrawable' => false])))->toBeFalse()
        ->and($method->allowsSavingType(savingTypeFor($this->cooperative, 'Tidak Aktif', ['is_active' => false])))->toBeFalse();
});

it('simpanan wajib tidak pernah boleh dipakai apa pun cakupannya', function (SavingBalanceScope $scope) {
    $mandatory = savingTypeFor($this->cooperative, 'Simpanan Wajib Sukarela', ['is_mandatory' => true]);

    expect(savingBalanceMethod($scope)->allowsSavingType($mandatory))->toBeFalse();
})->with([SavingBalanceScope::Voluntary, SavingBalanceScope::Withdrawable]);

it('menolak metode nonaktif, tanpa cakupan, bukan saldo simpanan, atau jenis milik koperasi lain', function () {
    $type = savingTypeFor($this->cooperative, 'Simpanan Sukarela');
    $other = Cooperative::create(['name' => 'Koperasi Lain', 'slug' => 'koperasi-lain-'.uniqid(), 'status' => 'active', 'type' => CooperativeType::KDKMP]);

    expect(savingBalanceMethod(SavingBalanceScope::Voluntary, ['is_active' => false])->allowsSavingType($type))->toBeFalse()
        ->and(savingBalanceMethod(null)->allowsSavingType($type))->toBeFalse()
        ->and(PaymentMethod::create([
            'cooperative_id' => $this->cooperative->id, 'name' => 'Tunai', 'type' => 'cash', 'is_active' => true, 'requires_proof' => false,
        ])->allowsSavingType($type))->toBeFalse()
        ->and(savingBalanceMethod(SavingBalanceScope::Voluntary)->allowsSavingType(savingTypeFor($other, 'Simpanan Sukarela')))->toBeFalse();
});

it('observer menghapus cakupan bila jenis bukan saldo simpanan', function () {
    $method = savingBalanceMethod(SavingBalanceScope::Voluntary);
    expect($method->fresh()->saving_balance_scope)->toBe(SavingBalanceScope::Voluntary);

    $method->update(['type' => 'cash']);

    expect($method->fresh()->saving_balance_scope)->toBeNull();
});

it('saldo simpanan tidak tampil di aplikasi anggota, simpanan, pinjaman, maupun kasir', function () {
    $balance = savingBalanceMethod(SavingBalanceScope::Voluntary);
    $cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id, 'name' => 'Tunai', 'type' => 'cash', 'is_active' => true, 'requires_proof' => false,
    ]);

    $selectable = PaymentMethod::query()->exceptInternalMethods()->pluck('id')->all();
    expect($selectable)->toContain($cash->id)->not->toContain($balance->id);

    $cashier = PaymentMethod::query()->forCashier()->pluck('id')->all();
    expect($cashier)->toContain($cash->id)->not->toContain($balance->id);

    $repository = app(PaymentMethodRepository::class);
    expect($repository->findActiveById($balance->id))->toBeNull()
        ->and($repository->findActiveById($cash->id))->not->toBeNull();
});

it('form mewajibkan cakupan simpanan untuk metode saldo simpanan', function () {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create(['cooperative_id' => $this->cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);

    Livewire::test(ListPaymentMethods::class)
        ->callAction(CreateAction::class, [
            'payment_mode' => 'manual',
            'type' => 'saving_balance',
            'name' => 'Saldo Simpanan',
            'saving_balance_scope' => null,
            'requires_proof' => false,
        ])
        ->assertHasActionErrors(['saving_balance_scope' => 'required']);
});

it('transaksi simpanan internal pelunasan kredit tidak memakai metode saldo simpanan', function () {
    $balance = savingBalanceMethod(SavingBalanceScope::Voluntary);
    $cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id, 'name' => 'Tunai', 'type' => 'cash', 'is_active' => true, 'requires_proof' => false,
    ]);
    $member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Internal',
        'member_number' => 'M-INT-001',
        'membership_status' => 'active',
        'phone' => '081200000099',
    ]);
    $account = SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => savingTypeFor($this->cooperative, 'Simpanan Sukarela')->id,
        'account_number' => 'ACC-INT-001',
        'balance' => 100000,
        'total_deposits' => 100000,
        'total_withdrawals' => 0,
    ]);

    $method = new ReflectionMethod(MemberCreditService::class, 'savingTransaction');
    $transaction = $method->invoke(app(MemberCreditService::class), $account, 'penarikan', 1000.0, 100000.0, 99000.0, null, 'Uji internal');

    expect($balance->id)->toBeLessThan($cash->id)
        ->and($transaction->payment_method_id)->toBe($cash->id);
});
