<?php

use App\Enums\CooperativeType;
use App\Enums\SavingInterestPayout;
use App\Filament\Resources\SavingTransactions\Pages\ListSavingTransactions;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingInterestRun;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use App\Services\SavingInterestService;
use App\Services\SavingTransactionSettlementService;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo('2026-03-15 10:00:00');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-proses-jasa-'.uniqid(),
        'name' => 'Koperasi Proses Jasa',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    foreach (['1101' => 'asset', '2101' => 'liability', '2110' => 'liability', '5201' => 'expense'] as $code => $type) {
        ChartOfAccount::create([
            'cooperative_id' => null,
            'code' => (string) $code,
            'name' => 'Akun '.$code,
            'account_type' => $type,
            'category' => 'Uji',
            'normal_balance' => in_array($type, ['asset', 'expense'], true) ? 'debit' : 'credit',
            'is_active' => true,
        ]);
    }

    $this->type = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'simpanan-sukarela',
        'minimum_amount' => 0,
        'is_active' => true,
        'interest_rate' => 12,
    ]);

    $this->account = function (int $balance): SavingAccount {
        $member = Member::create([
            'cooperative_id' => $this->cooperative->id,
            'full_name' => 'Anggota '.uniqid(),
            'member_number' => 'M-'.uniqid(),
            'membership_status' => 'active',
            'phone' => '0812'.random_int(10000000, 99999999),
        ]);

        return SavingAccount::updateOrCreate(
            ['member_id' => $member->id, 'saving_type_id' => $this->type->id],
            [
                'cooperative_id' => $this->cooperative->id,
                'account_number' => 'SA-'.uniqid(),
                'balance' => $balance,
                'total_deposits' => $balance,
                'total_withdrawals' => 0,
            ],
        );
    };

    $this->process = fn (): SavingInterestRun => app(SavingInterestService::class)
        ->process($this->cooperative->id, CarbonImmutable::parse('2026-02-01'));

    $this->journalLines = fn (): array => JournalEntry::where('reference_type', SavingInterestRun::class)
        ->sole()
        ->details()
        ->with('chartOfAccount')
        ->get()
        ->mapWithKeys(fn ($line): array => [
            $line->chartOfAccount->code => (float) $line->debit_amount - (float) $line->credit_amount,
        ])
        ->all();
});

it('menambah saldo sebesar jasa setelah pajak dan membuat satu jurnal yang seimbang', function (): void {
    $small = ($this->account)(1_000_000);
    $big = ($this->account)(30_000_000);

    $run = ($this->process)();

    expect((float) $small->fresh()->balance)->toBe(1_010_000.0)
        ->and((float) $big->fresh()->balance)->toBe(30_270_000.0)
        ->and((float) $run->total_gross)->toBe(310_000.0)
        ->and((float) $run->total_tax)->toBe(30_000.0)
        ->and(($this->journalLines)())->toBe(['5201' => 310_000.0, '2101' => -280_000.0, '2110' => -30_000.0]);

    $transaction = SavingTransaction::where('saving_account_id', $big->id)->sole();

    expect($transaction->transaction_type)->toBe('jasa')
        ->and((float) $transaction->amount)->toBe(270_000.0)
        ->and((float) $transaction->balance_after)->toBe(30_270_000.0)
        ->and($transaction->transaction_date->toDateString())->toBe('2026-02-28')
        // Jurnalnya satu untuk seluruh proses, bukan per transaksi seperti setoran.
        ->and(JournalEntry::where('reference_type', SavingTransaction::class)->count())->toBe(0);
});

it('mencatat kas keluar tanpa mengubah saldo bila jasa dibayar tunai', function (): void {
    $this->type->update(['interest_payout' => SavingInterestPayout::Cash]);
    $account = ($this->account)(1_000_000);

    ($this->process)();

    expect((float) $account->fresh()->balance)->toBe(1_000_000.0)
        ->and(SavingTransaction::count())->toBe(0)
        ->and(($this->journalLines)())->toBe(['5201' => 10_000.0, '1101' => -10_000.0]);
});

it('menolak memproses bulan yang sama dua kali', function (): void {
    $account = ($this->account)(1_000_000);
    ($this->process)();

    expect($this->process)->toThrow(Exception::class, 'sudah diproses')
        ->and((float) $account->fresh()->balance)->toBe(1_010_000.0)
        ->and(SavingInterestRun::count())->toBe(1);
});

it('tidak menyimpan apa pun bila akun jurnal tidak ada', function (): void {
    ChartOfAccount::where('code', '5201')->delete();
    $account = ($this->account)(1_000_000);

    expect($this->process)->toThrow(Exception::class, '5201')
        ->and((float) $account->fresh()->balance)->toBe(1_000_000.0)
        ->and(SavingInterestRun::count())->toBe(0)
        ->and(SavingTransaction::count())->toBe(0);
});

it('tidak mengizinkan transaksi jasa dibatalkan satu per satu', function (): void {
    ($this->account)(1_000_000);
    ($this->process)();

    app(SavingTransactionSettlementService::class)->cancelLastConfirmed(SavingTransaction::sole(), 'salah');
})->throws(RuntimeException::class, 'Jasa simpanan');

it('tidak membuat jurnal setoran untuk transaksi jasa lewat perintah susulan', function (): void {
    ($this->account)(1_000_000);
    ($this->process)();

    $this->artisan('journal:repost-savings', ['--apply' => true])->assertSuccessful();

    expect(JournalEntry::where('reference_type', SavingTransaction::class)->count())->toBe(0);
});

it('memproses jasa dari tombol di halaman transaksi simpanan', function (): void {
    $account = ($this->account)(1_000_000);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
    Gate::before(fn (): bool => true);

    Livewire::test(ListSavingTransactions::class)
        ->callAction('processInterest', ['month' => '2026-02'])
        ->assertHasNoActionErrors();

    expect((float) $account->fresh()->balance)->toBe(1_010_000.0);

    Livewire::test(ListSavingTransactions::class)
        ->mountAction('processInterest')
        ->assertMountedActionModalSee('sudah diproses');
});
