<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\CourierBankAccount;
use App\Models\CourierWithdrawal;
use App\Models\Loan;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-rek-'.uniqid(),
        'name' => 'Koperasi Rekening',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Pemilik Rekening',
        'member_number' => 'AG-REK-'.uniqid(),
        'membership_status' => 'active',
    ]);
    $this->bank = MemberBankAccount::create([
        'member_id' => $this->member->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Pemilik Rekening',
        'is_active' => true,
        'is_primary' => true,
    ]);

    $this->withdraw = function (string $status): void {
        $type = SavingType::create([
            'cooperative_id' => $this->cooperative->id,
            'name' => 'Simpanan Sukarela',
            'code' => 'SS'.uniqid(),
            'minimum_amount' => 10000,
            'is_active' => true,
        ]);
        $account = SavingAccount::create([
            'cooperative_id' => $this->cooperative->id,
            'member_id' => $this->member->id,
            'saving_type_id' => $type->id,
            'account_number' => 'SA-'.uniqid(),
            'balance' => 500000,
        ]);
        SavingWithdrawal::create([
            'cooperative_id' => $this->cooperative->id,
            'member_id' => $this->member->id,
            'saving_account_id' => $account->id,
            'member_bank_account_id' => $this->bank->id,
            'amount' => 100000,
            'status' => $status,
            'request_date' => now(),
        ]);
    };

    $this->change = fn (array $data) => $this->actingAs($this->user)
        ->putJson("/api/member-bank-accounts/{$this->bank->id}", $data);
});

it('mengunci rekening selama penarikan diproses', function (string $status, string $field, string $value): void {
    ($this->withdraw)($status);

    ($this->change)([$field => $value])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'member_bank_account.in_use');

    expect($this->bank->fresh()->{$field})->not->toBe($value);
})->with(['requested', 'approved'])->with([
    ['account_number', '9999999999'],
    ['bank_name', 'BCA'],
    ['account_holder_name', 'Orang Lain'],
]);

it('membolehkan perubahan setelah penarikan selesai', function (string $status): void {
    ($this->withdraw)($status);

    ($this->change)(['account_number' => '9999999999'])->assertSuccessful();
})->with(['disbursed', 'rejected', 'cancelled']);

it('tetap membolehkan perubahan selain data transfer', function (): void {
    ($this->withdraw)('requested');

    ($this->change)(['description' => 'Gaji', 'account_number' => '1234567890'])->assertSuccessful();
});

it('mengunci rekening tujuan pinjaman yang belum dicairkan', function (string $status): void {
    $type = LoanType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Pinjaman Uji',
        'code' => 'PU'.uniqid(),
        'interest_rate' => 1,
        'min_amount' => 100000,
        'admin_fee' => 0,
        'required_documents' => [],
        'max_amount' => 10000000,
        'min_tenor_months' => 1,
        'max_tenor_months' => 12,
        'is_active' => true,
    ]);
    Loan::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'loan_type_id' => $type->id,
        'member_bank_account_id' => $this->bank->id,
        'loan_number' => 'LN-'.uniqid(),
        'amount' => 1000000,
        'interest_rate' => 1,
        'admin_fee' => 0,
        'provision_fee' => 0,
        'other_fee' => 0,
        'term_months' => 10,
        'total_loan_amount' => 1100000,
        'application_date' => now(),
        'status' => $status,
    ]);

    ($this->change)(['account_number' => '9999999999'])->assertUnprocessable();
})->with(['pending', 'approved']);

it('mengunci seluruh data transfer rekening kurir yang sudah dipakai penarikan', function (string $field, string $value): void {
    $courier = Courier::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'code' => 'CR-'.uniqid(),
        'name' => 'Kurir',
        'nik' => '3201010101010003',
        'phone' => '081234567891',
        'vehicle_type' => 'motorcycle',
        'vehicle_number' => 'B1XYZ',
        'ktp' => 'couriers/ktp/a.jpg',
        'is_active' => true,
    ]);
    $account = CourierBankAccount::create([
        'courier_id' => $courier->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Kurir',
    ]);
    CourierWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'courier_id' => $courier->id,
        'courier_bank_id' => $account->id,
        'amount' => 50000,
        'status' => 'requested',
        'request_date' => now(),
    ]);

    $this->actingAs($this->user)
        ->putJson("/api/courier/bank-accounts/{$account->id}", [$field => $value])
        ->assertStatus(400)
        ->assertJsonPath('code', 'courier.bank_account_locked');
})->with([
    ['account_number', '9999999999'],
    ['bank_name', 'BCA'],
    ['account_holder_name', 'Orang Lain'],
]);
