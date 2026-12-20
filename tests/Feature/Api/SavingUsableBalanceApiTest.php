<?php

use App\Enums\CooperativeType;
use App\Enums\SavingBalanceScope;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-usable-'.uniqid(),
        'name' => 'Koperasi Saldo',
        'legal_number' => 'AHU-USABLE-001',
        'established_date' => '2020-01-15',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Saldo',
        'member_number' => 'M-USABLE-001',
        'membership_status' => 'active',
        'gender' => 'male',
        'phone' => '081234567890',
    ]);
});

function usableSavingType(string $name, array $overrides = []): SavingType
{
    return SavingType::create(array_merge([
        'cooperative_id' => test()->cooperative->id,
        'name' => $name,
        'code' => strtoupper(str_replace(' ', '-', $name)).'-'.uniqid(),
        'minimum_amount' => 0,
        'is_mandatory' => false,
        'is_withdrawable' => true,
        'is_active' => true,
    ], $overrides));
}

function usableAccount(SavingType $type, float $balance, ?Member $member = null): SavingAccount
{
    return SavingAccount::create([
        'cooperative_id' => test()->cooperative->id,
        'member_id' => ($member ?? test()->member)->id,
        'saving_type_id' => $type->id,
        'account_number' => 'ACC-'.uniqid(),
        'balance' => $balance,
        'total_deposits' => $balance,
        'total_withdrawals' => 0,
    ]);
}

function usableMethod(?SavingBalanceScope $scope, array $overrides = []): PaymentMethod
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

function usableWithdrawal(SavingAccount $account, float $amount, string $status): SavingWithdrawal
{
    return SavingWithdrawal::create([
        'cooperative_id' => test()->cooperative->id,
        'member_id' => $account->member_id,
        'saving_account_id' => $account->id,
        'amount' => $amount,
        'reason' => 'Keperluan anggota',
        'status' => $status,
        'request_date' => '2026-07-17',
    ]);
}

it('mengembalikan enabled false bila koperasi belum mengaktifkan metode saldo simpanan', function () {
    usableAccount(usableSavingType('Simpanan Sukarela'), 100000);

    $this->actingAs($this->user)->getJson('/api/v1/savings/usable-balance')
        ->assertSuccessful()
        ->assertJsonPath('data.enabled', false)
        ->assertJsonPath('data.payment_method', null)
        ->assertJsonPath('data.total_usable', 0)
        ->assertJsonCount(0, 'data.accounts');
});

it('mengabaikan metode nonaktif atau tanpa cakupan', function () {
    usableAccount(usableSavingType('Simpanan Sukarela'), 100000);
    usableMethod(SavingBalanceScope::Voluntary, ['is_active' => false]);
    usableMethod(null, ['name' => 'Tanpa Cakupan']);

    $this->actingAs($this->user)->getJson('/api/v1/savings/usable-balance')
        ->assertSuccessful()
        ->assertJsonPath('data.enabled', false);
});

it('cakupan sukarela hanya menampilkan simpanan sukarela', function () {
    usableAccount(usableSavingType('Simpanan Sukarela'), 100000);
    usableAccount(usableSavingType('Simpanan Berjangka'), 200000);
    usableAccount(usableSavingType('Simpanan Pokok', ['is_mandatory' => true, 'is_withdrawable' => false]), 300000);
    $method = usableMethod(SavingBalanceScope::Voluntary);

    $this->actingAs($this->user)->getJson('/api/v1/savings/usable-balance')
        ->assertSuccessful()
        ->assertJsonPath('data.enabled', true)
        ->assertJsonPath('data.payment_method.id', $method->id)
        ->assertJsonPath('data.payment_method.scope', 'voluntary')
        ->assertJsonPath('data.payment_method.scope_label', 'Hanya Simpanan Sukarela')
        ->assertJsonCount(1, 'data.accounts')
        ->assertJsonPath('data.accounts.0.saving_type.name', 'Simpanan Sukarela')
        ->assertJsonPath('data.accounts.0.balance', 100000)
        ->assertJsonPath('data.accounts.0.usable_amount', 100000)
        ->assertJsonPath('data.total_usable', 100000);
});

it('cakupan semua yang bisa ditarik menampilkan jenis tidak wajib tetapi tidak simpanan pokok atau wajib', function () {
    usableAccount(usableSavingType('Simpanan Sukarela'), 100000);
    usableAccount(usableSavingType('Simpanan Berjangka'), 200000);
    usableAccount(usableSavingType('Simpanan Wajib', ['is_mandatory' => true]), 300000);
    usableAccount(usableSavingType('Terkunci', ['is_withdrawable' => false]), 400000);
    usableMethod(SavingBalanceScope::Withdrawable);

    $this->actingAs($this->user)->getJson('/api/v1/savings/usable-balance')
        ->assertSuccessful()
        ->assertJsonCount(2, 'data.accounts')
        ->assertJsonPath('data.total_usable', 300000);
});

it('mengurangi saldo dengan penarikan yang masih menahan dan tidak pernah negatif', function () {
    $held = usableAccount(usableSavingType('Simpanan Sukarela'), 100000);
    usableWithdrawal($held, 30000, 'requested');
    usableWithdrawal($held, 20000, 'approved');
    usableWithdrawal($held, 40000, 'rejected');
    usableWithdrawal($held, 5000, 'disbursed');
    usableMethod(SavingBalanceScope::Withdrawable);

    $over = usableAccount(usableSavingType('Simpanan Berjangka'), 10000);
    usableWithdrawal($over, 25000, 'requested');

    $response = $this->actingAs($this->user)->getJson('/api/v1/savings/usable-balance')
        ->assertSuccessful()
        ->assertJsonCount(2, 'data.accounts');

    $byName = collect($response->json('data.accounts'))->keyBy('saving_type.name');

    expect($byName['Simpanan Sukarela']['reserved_amount'])->toEqual(50000)
        ->and($byName['Simpanan Sukarela']['usable_amount'])->toEqual(50000)
        ->and($byName['Simpanan Berjangka']['usable_amount'])->toEqual(0)
        ->and($response->json('data.total_usable'))->toEqual(50000);
});

it('tidak menampilkan rekening anggota lain atau koperasi lain', function () {
    $type = usableSavingType('Simpanan Sukarela');
    usableAccount($type, 100000);

    $otherMember = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Lain',
        'member_number' => 'M-USABLE-002',
        'membership_status' => 'active',
        'phone' => '081200000009',
    ]);
    usableAccount($type, 999000, $otherMember);
    usableMethod(SavingBalanceScope::Voluntary);

    $otherCooperative = Cooperative::create([
        'slug' => 'koperasi-lain-'.uniqid(),
        'name' => 'Koperasi Lain',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    PaymentMethod::create([
        'cooperative_id' => $otherCooperative->id,
        'name' => 'Saldo Lain',
        'type' => PaymentMethod::TYPE_SAVING_BALANCE,
        'is_active' => true,
        'requires_proof' => false,
        'saving_balance_scope' => SavingBalanceScope::Withdrawable,
    ]);

    $this->actingAs($this->user)->getJson('/api/v1/savings/usable-balance')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.accounts')
        ->assertJsonPath('data.total_usable', 100000);
});

it('menolak akses tanpa login', function () {
    $this->getJson('/api/v1/savings/usable-balance')->assertUnauthorized();
});
