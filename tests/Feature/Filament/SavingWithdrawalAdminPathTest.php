<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\SavingAccounts\Pages\EditSavingAccount;
use App\Filament\Resources\SavingAccounts\RelationManagers\SavingTransactionsRelationManager;
use App\Filament\Resources\SavingTransactions\Pages\ListSavingTransactions;
use App\Filament\Resources\SavingWithdrawals\Pages\CreateSavingWithdrawal;
use App\Filament\Resources\SavingWithdrawals\Pages\ListSavingWithdrawals;
use App\Imports\SavingTransactionImport;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;
use App\Services\SavingTransactionSettlementService;
use App\Services\SavingWithdrawalService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-tarik-'.uniqid(),
        'name' => 'Koperasi Tarik',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $this->member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Tarik',
        'member_number' => 'M-TARIK-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $account = fn (string $code, bool $withdrawable): SavingAccount => SavingAccount::updateOrCreate(
        [
            'member_id' => $this->member->id,
            'saving_type_id' => SavingType::create([
                'cooperative_id' => $cooperative->id,
                'name' => 'Simpanan '.$code,
                'code' => $code,
                'minimum_amount' => 10000,
                'is_withdrawable' => $withdrawable,
                'is_active' => true,
            ])->id,
        ],
        [
            'cooperative_id' => $cooperative->id,
            'account_number' => 'ACC-'.$code,
            'balance' => 100000,
            'total_deposits' => 100000,
            'total_withdrawals' => 0,
        ],
    );
    $this->locked = $account('POKOK', false);
    $this->open = $account('SUKARELA', true);

    $this->bankAccount = MemberBankAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $this->member->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Anggota Tarik',
        'is_active' => true,
        'is_primary' => true,
    ]);

    $this->transaction = fn (SavingAccount $savingAccount): SavingTransaction => SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $savingAccount->id,
        'payment_method_id' => $this->paymentMethod->id,
        'transaction_type' => 'penarikan',
        'amount' => 20000,
        'balance_before' => 0,
        'balance_after' => 0,
        'confirmation_status' => 'pending',
        'reference_number' => 'TRX'.uniqid(),
        'transaction_date' => now()->toDateString(),
    ]);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Gate::before(fn (): bool => true);
});

it('membatalkan pencairan bila tidak ada metode pembayaran aktif untuk mencatatnya', function (): void {
    $this->paymentMethod->update(['is_active' => false]);
    $withdrawal = SavingWithdrawal::create([
        'cooperative_id' => $this->open->cooperative_id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->open->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'amount' => 25000,
        'status' => 'approved',
        'request_date' => now()->toDateString(),
    ]);

    expect(fn () => app(SavingWithdrawalService::class)->disburse($withdrawal, ['disbursement_method' => 'cash']))
        ->toThrow(RuntimeException::class, 'metode pembayaran');

    expect($withdrawal->refresh()->status)->toBe('approved')
        ->and((float) $this->open->refresh()->balance)->toBe(100000.0);
});

it('menolak konfirmasi transaksi penarikan dari simpanan yang tidak dapat ditarik', function (): void {
    $transaction = ($this->transaction)($this->locked);

    expect(fn () => app(SavingTransactionSettlementService::class)->settle($transaction, auth()->id()))
        ->toThrow(RuntimeException::class, 'tidak dapat ditarik');

    expect((float) $this->locked->refresh()->balance)->toBe(100000.0);
});

it('tidak menyisakan transaksi saat impor penarikan ditolak', function (): void {
    $import = new SavingTransactionImport;
    $import->collection(collect([collect([
        'no_rekening' => $this->locked->account_number,
        'jenis_transaksi' => 'penarikan',
        'jumlah' => 20000,
        'metode_pembayaran' => 'cash',
        'tanggal_transaksi' => now()->toDateString(),
    ])]));

    expect(SavingTransaction::count())->toBe(0)
        ->and((float) $this->locked->refresh()->balance)->toBe(100000.0);
});

it('hanya menerima rekening yang dapat ditarik di form penarikan admin', function (): void {
    // Di aplikasi, koperasi diisi oleh tenancy panel yang tidak di-boot dalam tes.
    SavingWithdrawal::creating(function (SavingWithdrawal $withdrawal): void {
        $withdrawal->cooperative_id ??= $this->open->cooperative_id;
    });

    $submit = fn (SavingAccount $account) => Livewire::test(CreateSavingWithdrawal::class)
        ->fillForm([
            'member_id' => $this->member->id,
            'saving_account_id' => $account->id,
            'member_bank_account_id' => $this->bankAccount->id,
            'amount' => 20000,
            'request_date' => now()->toDateString(),
        ])
        ->call('create');

    $submit($this->locked)->assertHasFormErrors(['saving_account_id']);
    $submit($this->open)->assertHasNoFormErrors(['saving_account_id']);
});

it('tidak menawarkan penarikan pada rekening yang tidak dapat ditarik', function (): void {
    Livewire::test(SavingTransactionsRelationManager::class, ['ownerRecord' => $this->locked, 'pageClass' => EditSavingAccount::class])
        ->callAction(TestAction::make('create')->table(), [
            'transaction_type' => 'penarikan',
            'amount' => 20000,
            'payment_method_id' => $this->paymentMethod->id,
            'transaction_date' => now()->toDateString(),
        ])
        ->assertHasFormErrors(['transaction_type']);

    expect(SavingTransaction::count())->toBe(0);
});

it('menawarkan pembatalan untuk penarikan yang sudah disetujui', function (): void {
    $withdrawal = SavingWithdrawal::withoutEvents(fn () => SavingWithdrawal::create([
        'cooperative_id' => $this->open->cooperative_id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->open->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'amount' => 25000,
        'status' => 'approved',
        'request_date' => now()->toDateString(),
        'bank_reference_number' => 'WD-BATAL-1',
    ]));

    Livewire::test(ListSavingWithdrawals::class)
        ->callAction(TestAction::make('reject')->table($withdrawal), ['approval_notes' => 'Tidak jadi']);

    expect($withdrawal->refresh()->status)->toBe('rejected');
});

it('memberi tahu bahwa transaksi impor langsung dikonfirmasi', function (): void {
    Storage::fake('local');
    Excel::fake();

    Livewire::test(ListSavingTransactions::class)
        ->callAction('import_excel', ['file' => UploadedFile::fake()->create(
            'simpanan.xlsx',
            1,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        )])
        ->assertNotified(
            Notification::make()
                ->title('Import Berhasil!')
                ->body('Berhasil import 0 transaksi. Semua transaksi sudah dikonfirmasi dan saldo rekening sudah diperbarui.')
                ->success()
                ->duration(5000),
        );
});

it('menampilkan dan mencairkan penarikan tunai yang tidak punya rekening bank', function (): void {
    $withdrawal = SavingWithdrawal::create([
        'cooperative_id' => $this->open->cooperative_id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->open->id,
        'amount' => 25000,
        'status' => 'approved',
        'disbursement_method' => 'cash',
        'request_date' => now()->toDateString(),
    ]);

    Livewire::test(ListSavingWithdrawals::class)
        ->assertCanSeeTableRecords([$withdrawal])
        ->callAction(TestAction::make('disburse')->table($withdrawal), ['disbursement_method' => 'cash'])
        ->assertHasNoFormErrors();

    expect($withdrawal->fresh()->status)->toBe('disbursed');
});

it('mencatat metode pembayaran yang sesuai dengan cara pencairan', function (string $method, string $expectedType): void {
    $this->paymentMethod->delete();
    $make = fn (string $type): PaymentMethod => PaymentMethod::create([
        'cooperative_id' => $this->open->cooperative_id,
        'name' => $type,
        'type' => $type,
        'is_active' => true,
    ]);
    // QRIS dibuat paling dulu supaya "yang tertua" tidak kebetulan benar.
    collect(['qris', 'cash', 'bank_transfer'])->each($make);

    $withdrawal = SavingWithdrawal::create([
        'cooperative_id' => $this->open->cooperative_id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->open->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'amount' => 25000,
        'status' => 'approved',
        'request_date' => now()->toDateString(),
    ]);

    app(SavingWithdrawalService::class)->disburse($withdrawal, ['disbursement_method' => $method]);

    $transaction = SavingTransaction::query()->where('transaction_type', 'penarikan')->sole();

    expect($transaction->paymentMethod->type)->toBe($expectedType);
})->with([
    ['cash', 'cash'],
    ['transfer', 'bank_transfer'],
]);

// Lazy loading baru ditolak bila relasinya termuat lebih dari satu, jadi rekeningnya harus beda.
it('menampilkan lebih dari satu penarikan tanpa lazy loading', function (): void {
    $withdrawals = collect([$this->open, $this->locked])->map(fn (SavingAccount $account): SavingWithdrawal => SavingWithdrawal::create([
        'cooperative_id' => $this->open->cooperative_id,
        'member_id' => $this->member->id,
        'saving_account_id' => $account->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'amount' => 25000,
        'status' => 'requested',
        'request_date' => now()->toDateString(),
    ]));

    Livewire::test(ListSavingWithdrawals::class)->assertCanSeeTableRecords($withdrawals);
});
