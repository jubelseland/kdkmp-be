<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\SavingAccounts\Pages\EditSavingAccount;
use App\Filament\Resources\SavingAccounts\RelationManagers\SavingTransactionsRelationManager;
use App\Filament\Resources\SavingObligations\Pages\ListSavingObligations;
use App\Filament\Resources\SavingTransactions\Pages\ListSavingTransactions;
use App\Filament\Resources\SavingWithdrawals\Pages\ListSavingWithdrawals;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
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
        'slug' => 'koperasi-izin-'.uniqid(),
        'name' => 'Koperasi Izin',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Izin',
        'member_number' => 'M-IZIN-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKA-IZIN',
        'minimum_amount' => 10000,
        'is_active' => true,
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $this->account = SavingAccount::updateOrCreate(
        ['member_id' => $member->id, 'saving_type_id' => $savingType->id],
        [
            'cooperative_id' => $cooperative->id,
            'account_number' => 'ACC-IZIN-1',
            'balance' => 100000,
            'total_deposits' => 100000,
            'total_withdrawals' => 0,
        ],
    );

    $transaction = fn (string $status): SavingTransaction => SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $this->account->id,
        'payment_method_id' => $paymentMethod->id,
        'transaction_type' => 'sukarela',
        'amount' => 20000,
        'balance_before' => 0,
        'balance_after' => 0,
        'confirmation_status' => $status,
        'reference_number' => 'TRX'.uniqid(),
        'transaction_date' => now()->toDateString(),
    ]);
    $this->pending = $transaction('pending');
    $this->confirmed = $transaction('confirmed');

    $bankAccount = MemberBankAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Anggota Izin',
        'is_active' => true,
        'is_primary' => true,
    ]);

    $withdrawal = fn (string $status): SavingWithdrawal => SavingWithdrawal::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_account_id' => $this->account->id,
        'member_bank_account_id' => $bankAccount->id,
        'amount' => 25000,
        'status' => $status,
        'request_date' => now()->toDateString(),
    ]);
    $this->requested = $withdrawal('requested');
    $this->approved = $withdrawal('approved');

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));

    $this->grant = function (string ...$extra): void {
        Gate::before(function ($user, string $ability) use ($extra): ?bool {
            $isViewing = in_array($ability, ['viewAny', 'view'], true)
                || str_starts_with($ability, 'View');

            return $isViewing || in_array($ability, $extra, true) ? true : null;
        });
    };

    $this->moneyActions = fn (): array => [
        [ListSavingTransactions::class, [], TestAction::make('approve')->table($this->pending)],
        [ListSavingTransactions::class, [], TestAction::make('reject')->table($this->pending)],
        [ListSavingTransactions::class, [], TestAction::make('cancel')->table($this->confirmed)],
        [ListSavingTransactions::class, [], TestAction::make('bulk_approve')->table()->bulk()],
        [ListSavingTransactions::class, [], TestAction::make('bulk_reject')->table()->bulk()],
        [ListSavingTransactions::class, [], TestAction::make('import_excel')],
        [ListSavingWithdrawals::class, [], TestAction::make('approve')->table($this->requested)],
        [ListSavingWithdrawals::class, [], TestAction::make('reject')->table($this->requested)],
        [ListSavingWithdrawals::class, [], TestAction::make('disburse')->table($this->approved)],
        [ListSavingObligations::class, [], TestAction::make('mark_paid')->table()->bulk()],
        ...array_map(fn (string $name): array => [
            SavingTransactionsRelationManager::class,
            ['ownerRecord' => $this->account, 'pageClass' => EditSavingAccount::class],
            TestAction::make($name)->table($this->pending),
        ], ['approve', 'reject']),
    ];
});

it('menyembunyikan aksi yang memindahkan uang dari pengguna yang hanya boleh melihat', function (): void {
    ($this->grant)();

    foreach (($this->moneyActions)() as [$component, $parameters, $action]) {
        Livewire::test($component, $parameters)->set('activeTab', 'all')->assertActionHidden($action);
    }
});

it('menampilkan aksi yang memindahkan uang kepada pengguna yang berizin', function (): void {
    ($this->grant)(
        'Update:SavingTransaction',
        'Create:SavingTransaction',
        'Update:SavingWithdrawal',
        'Update:SavingObligation',
    );

    foreach (($this->moneyActions)() as [$component, $parameters, $action]) {
        Livewire::test($component, $parameters)->set('activeTab', 'all')->assertActionVisible($action);
    }
});

it('tidak menghapus transaksi terkonfirmasi lewat aksi massal, walau berizin hapus', function (): void {
    ($this->grant)('Delete:SavingTransaction');

    Livewire::test(SavingTransactionsRelationManager::class, ['ownerRecord' => $this->account, 'pageClass' => EditSavingAccount::class])
        ->selectTableRecords([$this->pending, $this->confirmed])
        ->callAction(TestAction::make('delete')->table()->bulk());

    $this->assertSoftDeleted($this->pending);
    $this->assertNotSoftDeleted($this->confirmed);
});
