<?php

use App\Enums\CooperativeType;
use App\Exceptions\SavingOperationException;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Services\SavingWithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-kunci-'.uniqid(),
        'name' => 'Koperasi Kunci',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Kunci',
        'member_number' => 'M-KUNCI-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKA-KUNCI',
        'minimum_amount' => 10000,
        'is_withdrawable' => true,
        'is_active' => true,
    ]);

    $this->account = SavingAccount::updateOrCreate(
        ['member_id' => $this->member->id, 'saving_type_id' => $savingType->id],
        [
            'cooperative_id' => $cooperative->id,
            'account_number' => 'ACC-KUNCI-1',
            'balance' => 100000,
            'total_deposits' => 100000,
            'total_withdrawals' => 0,
        ],
    );

    $bankAccount = MemberBankAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $this->member->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Anggota Kunci',
        'is_active' => true,
        'is_primary' => true,
    ]);

    $this->service = app(SavingWithdrawalService::class);

    $this->request = fn (int $amount): SavingWithdrawal => $this->service->create($this->member, [
        'saving_account_id' => $this->account->id,
        'member_bank_account_id' => $bankAccount->id,
        'amount' => $amount,
    ]);

    $this->existing = fn (int $amount, string $status): SavingWithdrawal => SavingWithdrawal::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->account->id,
        'member_bank_account_id' => $bankAccount->id,
        'amount' => $amount,
        'status' => $status,
        'request_date' => now()->toDateString(),
    ]);
});

it('menghitung penarikan yang menunggu dan disetujui saat menerima permintaan baru', function (string $status): void {
    ($this->existing)(80000, $status);

    expect(fn () => ($this->request)(30000))->toThrow(SavingOperationException::class, 'melebihi saldo');

    expect(($this->request)(20000)->status)->toBe('requested');
})->with(['requested', 'approved']);

it('tidak menghitung penarikan yang sudah ditolak, dibatalkan, atau dicairkan', function (string $status): void {
    ($this->existing)(80000, $status);

    expect(($this->request)(100000)->status)->toBe('requested');
})->with(['rejected', 'cancelled', 'disbursed']);

it('menolak persetujuan yang membuat total disetujui melebihi saldo', function (): void {
    ($this->existing)(80000, 'approved');
    $second = ($this->existing)(30000, 'requested');

    expect(fn () => $this->service->approve($second))->toThrow(RuntimeException::class, 'melebihi saldo');

    expect($second->refresh()->status)->toBe('requested');
});

it('mengunci baris penarikan sebelum mengubah statusnya', function (Closure $action): void {
    $withdrawal = ($this->existing)(20000, 'requested');

    DB::enableQueryLog();
    $action($this->service, $this->member, $withdrawal);

    $locked = collect(DB::getQueryLog())->contains(
        fn (array $query): bool => str_contains($query['query'], 'from `saving_withdrawals`')
            && str_contains($query['query'], 'for update'),
    );

    expect($locked)->toBeTrue();
})->with([
    'batal' => [fn ($service, $member, $withdrawal) => $service->cancel($member, $withdrawal->id)],
    'setujui' => [fn ($service, $member, $withdrawal) => $service->approve($withdrawal)],
    'tolak' => [fn ($service, $member, $withdrawal) => $service->reject($withdrawal, 'Tidak lengkap')],
]);

it('dapat membatalkan penarikan yang sudah disetujui sehingga saldonya bisa diajukan lagi', function (): void {
    $withdrawal = ($this->existing)(80000, 'approved');

    $this->service->reject($withdrawal, 'Anggota batal mengambil');

    expect($withdrawal->refresh()->status)->toBe('rejected')
        ->and($withdrawal->approval_notes)->toBe('Anggota batal mengambil')
        ->and((float) $this->account->refresh()->balance)->toBe(100000.0)
        ->and(($this->request)(100000)->status)->toBe('requested');
});

it('tidak dapat menolak penarikan yang sudah selesai', function (string $status): void {
    $withdrawal = ($this->existing)(80000, $status);

    expect(fn () => $this->service->reject($withdrawal, 'Terlambat'))->toThrow(RuntimeException::class);

    expect($withdrawal->refresh()->status)->toBe($status);
})->with(['disbursed', 'cancelled', 'rejected']);
