<?php

use App\Enums\CooperativeType;
use App\Exceptions\MemberResignationOperationException;
use App\Filament\Resources\MemberResignations\Pages\CreateMemberResignation;
use App\Filament\Resources\SavingWithdrawals\Pages\ListSavingWithdrawals;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\MemberResignation;
use App\Models\PaymentMethod;
use App\Models\ProgramAccount;
use App\Models\ProgramPackage;
use App\Models\ProgramType;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;
use App\Services\MemberResignationService;
use App\Services\SavingWithdrawalService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-selesai-'.uniqid(),
        'name' => 'Koperasi Selesai',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Selesai',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);
    PaymentMethod::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Tunai', 'type' => 'cash', 'is_active' => true]);

    $this->accounts = collect(['Simpanan Pokok' => 100000, 'Simpanan Sukarela' => 75000, 'Simpanan Hari Raya' => 0])
        ->map(function (int $balance, string $name): SavingAccount {
            $type = SavingType::create([
                'cooperative_id' => $this->cooperative->id,
                'name' => $name,
                'code' => $name,
                'minimum_amount' => 10000,
                'is_active' => true,
            ]);

            return SavingAccount::updateOrCreate(
                ['member_id' => $this->member->id, 'saving_type_id' => $type->id],
                ['cooperative_id' => $this->cooperative->id, 'account_number' => 'ACC-'.$type->id, 'balance' => $balance, 'total_deposits' => $balance, 'total_withdrawals' => 0],
            );
        });
    SavingObligation::query()->where('member_id', $this->member->id)->forceDelete();

    $this->resignation = MemberResignation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'reason' => 'Pindah domisili ke luar daerah',
        'status' => 'pending',
    ]);
    $this->approve = fn () => app(MemberResignationService::class)->approve($this->resignation, $this->user->id);
});

it('membuat penarikan siap cair untuk setiap saldo, bukan langsung memotong saldo', function (): void {
    ($this->approve)();

    $withdrawals = SavingWithdrawal::query()->where('member_id', $this->member->id)->get();

    expect($withdrawals)->toHaveCount(2)
        ->and($withdrawals->pluck('status')->unique()->all())->toBe(['approved'])
        ->and((float) $withdrawals->sum('amount'))->toBe(175000.0)
        ->and($withdrawals->pluck('member_bank_account_id')->filter()->all())->toBe([])
        ->and($this->accounts->map(fn (SavingAccount $account) => (float) $account->fresh()->balance)->sum())->toBe(175000.0)
        ->and(SavingTransaction::query()->where('transaction_type', 'penarikan')->count())->toBe(0);
});

it('memakai rekening bank utama anggota sebagai tujuan transfer bila ada', function (): void {
    $bank = MemberBankAccount::create([
        'member_id' => $this->member->id,
        'bank_name' => 'Bank Uji',
        'account_number' => '1234567890',
        'account_holder_name' => 'Anggota Selesai',
        'is_primary' => true,
        'is_active' => true,
    ]);

    ($this->approve)();

    expect(SavingWithdrawal::query()->pluck('member_bank_account_id')->unique()->all())->toBe([$bank->id]);
});

it('mengosongkan saldo setelah pengurus mencairkan penarikannya', function (): void {
    ($this->approve)();

    SavingWithdrawal::query()->get()->each(
        fn (SavingWithdrawal $withdrawal) => app(SavingWithdrawalService::class)->disburse($withdrawal, ['disbursement_method' => 'cash'], $this->user->id),
    );

    expect($this->accounts->map(fn (SavingAccount $account) => (float) $account->fresh()->balance)->sum())->toBe(0.0)
        ->and(SavingWithdrawal::query()->where('status', 'disbursed')->count())->toBe(2)
        ->and(SavingTransaction::query()->where('transaction_type', 'penarikan')->sum('amount'))->toEqual(175000);
});
it('membatalkan tagihan belum dibayar dan menutup yang dibayar sebagian', function (): void {
    $type = $this->accounts['Simpanan Pokok']->savingType;
    $make = fn (int $month): SavingObligation => SavingObligation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $type->id,
        'period_year' => 2026,
        'period_month' => $month,
        'status' => 'pending',
    ]);
    $unpaid = $make(1);
    $partial = $make(2);
    $partial->update(['paid_amount' => 4000]);
    $paid = $make(3);
    $paid->update(['paid_amount' => 10000, 'status' => 'paid']);

    ($this->approve)();

    expect($unpaid->fresh()->trashed())->toBeTrue()
        ->and($partial->fresh()->only(['status', 'obligated_amount', 'remaining_amount']))
        ->toEqual(['status' => 'paid', 'obligated_amount' => '4000.00', 'remaining_amount' => '0.00'])
        ->and($paid->fresh()->obligated_amount)->toEqual('10000.00');
});

it('menahan persetujuan selama masih ada urusan yang menggantung', function (Closure $arrange, string $code): void {
    $arrange->call($this);

    try {
        ($this->approve)();
        $this->fail('Persetujuan seharusnya ditahan.');
    } catch (MemberResignationOperationException $exception) {
        expect($exception->errorCode)->toBe($code);
    }

    expect($this->resignation->fresh()->status)->toBe('pending')
        ->and($this->member->fresh()->membership_status)->toBe('active')
        ->and((float) $this->accounts['Simpanan Pokok']->fresh()->balance)->toBe(100000.0);
})->with([
    'transaksi menunggu' => [function (): void {
        SavingTransaction::create([
            'cooperative_id' => $this->cooperative->id,
            'saving_account_id' => $this->accounts['Simpanan Sukarela']->id,
            'payment_method_id' => PaymentMethod::query()->value('id'),
            'transaction_type' => 'sukarela',
            'amount' => 10000,
            'balance_before' => 75000,
            'balance_after' => 85000,
            'confirmation_status' => 'pending',
            'reference_number' => 'TRX-GANTUNG',
            'transaction_date' => now(),
        ]);
    }, 'resignation.has_pending_saving'],
    'penarikan diproses' => [function (): void {
        SavingWithdrawal::create([
            'cooperative_id' => $this->cooperative->id,
            'saving_account_id' => $this->accounts['Simpanan Sukarela']->id,
            'member_id' => $this->member->id,
            'withdrawal_number' => 'WD-GANTUNG',
            'amount' => 10000,
            'status' => 'requested',
            'request_date' => now(),
        ]);
    }, 'resignation.has_pending_saving'],
    'tabungan program' => [function (): void {
        $programType = ProgramType::create(['code' => 'UMROH-'.uniqid(), 'name' => 'Umroh', 'is_active' => true]);
        $package = ProgramPackage::create([
            'cooperative_id' => $this->cooperative->id,
            'program_type_id' => $programType->id,
            'name' => 'Paket Uji',
            'price' => 1000000,
            'is_active' => true,
        ]);
        ProgramAccount::create([
            'cooperative_id' => $this->cooperative->id,
            'member_id' => $this->member->id,
            'program_package_id' => $package->id,
            'account_number' => 'PROG-GANTUNG',
            'target_amount' => 1000000,
            'tenor_months' => 12,
            'monthly_deposit' => 100000,
            'start_date' => '2026-01-01',
            'end_date' => '2027-01-01',
            'balance' => 200000,
            'status' => 'saving',
        ]);
    }, 'resignation.has_program_balance'],
]);

it('menagih Simpanan Pokok lagi ketika anggota yang sudah keluar mendaftar ulang', function (): void {
    ($this->approve)();
    SavingWithdrawal::query()->get()->each(
        fn (SavingWithdrawal $withdrawal) => app(SavingWithdrawalService::class)->disburse($withdrawal, ['disbursement_method' => 'cash'], $this->user->id),
    );

    $pokokType = $this->accounts['Simpanan Pokok']->savingType;
    $paid = SavingObligation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $pokokType->id,
        'period_year' => 2025,
        'period_month' => 1,
        'status' => 'paid',
    ]);
    $paid->update(['paid_amount' => 10000, 'status' => 'paid']);

    $this->member->update(['membership_status' => 'pending', 'join_date' => now()]);
    $this->member->approve();

    $fresh = SavingObligation::query()->where('member_id', $this->member->id)->where('saving_type_id', $pokokType->id)->where('status', '!=', 'paid')->get();

    expect($fresh)->toHaveCount(1)
        ->and($fresh->first()->period_year)->toBe((int) now()->year);
});

it('tidak menagih Simpanan Pokok kedua kali selama pokok anggota masih tersimpan', function (): void {
    $pokokType = $this->accounts['Simpanan Pokok']->savingType;
    $paid = SavingObligation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $pokokType->id,
        'period_year' => 2025,
        'period_month' => 1,
        'status' => 'paid',
    ]);
    $paid->update(['paid_amount' => 10000, 'status' => 'paid']);

    $this->member->ensureSimpananPokokObligation($pokokType);

    expect(SavingObligation::query()->where('member_id', $this->member->id)->count())->toBe(1);
});

it('menolak pengajuan dari panel bila sudah ada pengajuan menunggu atau masih ada pinjaman', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs($this->user);
    Gate::before(fn (): bool => true);

    // Sudah ada satu pengajuan menunggu dari beforeEach.
    Livewire::test(CreateMemberResignation::class)
        ->fillForm(['member_id' => $this->member->id, 'reason' => 'Pengajuan kedua yang seharusnya ditolak', 'request_date' => now()->toDateString()])
        ->call('create')
        ->assertNotified('Pengajuan belum dapat dibuat');

    expect(MemberResignation::query()->where('member_id', $this->member->id)->count())->toBe(1);
});

it('menolak penghapusan pengajuan yang sudah disetujui atau ditolak', function (string $status): void {
    $this->resignation->update(['status' => $status]);

    expect($this->resignation->delete())->toBeFalse()
        ->and($this->resignation->fresh()->trashed())->toBeFalse();
})->with(['approved', 'rejected']);

it('tetap boleh menghapus pengajuan yang masih menunggu', function (): void {
    expect($this->resignation->delete())->toBeTrue();
});

it('tidak membolehkan penarikan hasil pengunduran diri dibatalkan atau ditolak', function (): void {
    ($this->approve)();
    $withdrawal = SavingWithdrawal::query()->firstOrFail();

    expect(fn () => app(SavingWithdrawalService::class)->reject($withdrawal, 'Salah setuju', $this->user->id))
        ->toThrow(RuntimeException::class, 'pengunduran diri')
        ->and($withdrawal->fresh()->status)->toBe('approved');
});

it('menyembunyikan tombol tolak pada penarikan hasil pengunduran diri tetapi tidak pada penarikan biasa', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs($this->user);
    Gate::before(fn (): bool => true);

    ($this->approve)();
    $fromResignation = SavingWithdrawal::query()->firstOrFail();
    $ordinary = SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->accounts['Simpanan Sukarela']->id,
        'amount' => 5000,
        'reason' => 'Kebutuhan pribadi',
        'status' => 'requested',
        'request_date' => now()->toDateString(),
    ]);

    Livewire::test(ListSavingWithdrawals::class)
        ->set('activeTab', 'all')
        ->assertActionHidden(TestAction::make('reject')->table($fromResignation))
        ->assertActionVisible(TestAction::make('reject')->table($ordinary))
        ->assertActionVisible(TestAction::make('disburse')->table($fromResignation));
});

it('tidak membolehkan penarikan hasil pengunduran diri dihapus', function (): void {
    ($this->approve)();
    $withdrawal = SavingWithdrawal::query()->firstOrFail();

    expect($withdrawal->delete())->toBeFalse()
        ->and($withdrawal->fresh()->trashed())->toBeFalse();
});
