<?php

use App\Enums\CooperativeType;
use App\Imports\SavingTransactionImport;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = fn (string $name): Cooperative => Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-jurnal-'.uniqid(),
        'name' => $name,
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->cooperative = $cooperative('Koperasi Jurnal');
    $this->otherCooperative = $cooperative('Koperasi Lain');

    $member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Jurnal',
        'member_number' => 'M-JURNAL-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKA-JURNAL',
        'minimum_amount' => 10000,
        'is_active' => true,
    ]);

    $this->account = SavingAccount::updateOrCreate(
        ['member_id' => $member->id, 'saving_type_id' => $savingType->id],
        [
            'cooperative_id' => $this->cooperative->id,
            'account_number' => 'ACC-JURNAL-1',
            'balance' => 0,
            'total_deposits' => 0,
            'total_withdrawals' => 0,
        ],
    );

    $this->paymentMethod = fn (Cooperative $owner, string $type = 'cash'): PaymentMethod => PaymentMethod::create([
        'cooperative_id' => $owner->id,
        'name' => 'Metode '.$type,
        'type' => $type,
        'is_active' => true,
    ]);

    $this->chartOfAccounts = function (): void {
        foreach (['1101' => ['Kas', 'asset', 'debit'], '2101' => ['Simpanan Sukarela', 'liability', 'credit']] as $code => [$name, $type, $balance]) {
            ChartOfAccount::create([
                'cooperative_id' => null,
                'code' => (string) $code,
                'name' => $name,
                'account_type' => $type,
                'category' => $name,
                'normal_balance' => $balance,
                'is_active' => true,
            ]);
        }
    };

    $this->row = fn (array $overrides = []) => collect([
        'no_rekening' => 'ACC-JURNAL-1',
        'jenis_transaksi' => 'sukarela',
        'jumlah' => 20000,
        'metode_pembayaran' => 'cash',
        'tanggal_transaksi' => '2026-12-01',
        'deskripsi' => 'Setoran kolektif',
        ...$overrides,
    ]);

    $this->import = function (array $rows): SavingTransactionImport {
        $import = new SavingTransactionImport;
        $import->collection(collect($rows));

        return $import;
    };

    $this->confirmedDeposit = fn (): SavingTransaction => SavingTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'saving_account_id' => $this->account->id,
        'payment_method_id' => ($this->paymentMethod)($this->cooperative)->id,
        'transaction_type' => 'sukarela',
        'amount' => 20000,
        'balance_before' => 0,
        'balance_after' => 20000,
        'confirmation_status' => 'confirmed',
        'reference_number' => 'TRX'.uniqid(),
        'transaction_date' => now()->toDateString(),
    ]);

    $this->admin = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    setPermissionsTeamId($this->cooperative->id);
    $this->admin->givePermissionTo(Permission::findOrCreate('receive_admin_notifications'));
    $this->actingAs($this->admin);

    $this->journalAlerts = fn (): int => $this->admin->notifications()->get()
        ->filter(fn ($notification): bool => $notification->data['title'] === 'Jurnal gagal dibuat')
        ->count();
});

it('memberi tahu pengurus saat jurnal transaksi simpanan gagal dibuat', function (): void {
    ($this->confirmedDeposit)();

    expect(($this->journalAlerts)())->toBe(1);
});

it('tidak mengirim peringatan bila jurnal berhasil dibuat', function (): void {
    ($this->chartOfAccounts)();

    ($this->confirmedDeposit)();

    expect(($this->journalAlerts)())->toBe(0)
        ->and(JournalEntry::count())->toBe(1);
});

it('membuat ulang jurnal yang gagal hanya bila diminta dengan --apply', function (): void {
    $transaction = ($this->confirmedDeposit)();
    ($this->chartOfAccounts)();

    $this->artisan('journal:repost-savings')
        ->expectsOutputToContain($transaction->reference_number)
        ->assertSuccessful();

    expect(JournalEntry::count())->toBe(0);

    $this->artisan('journal:repost-savings --apply')->assertSuccessful();
    $this->artisan('journal:repost-savings --apply')->assertSuccessful();

    expect(JournalEntry::where('reference_id', $transaction->id)->count())->toBe(1);
});

it('tidak membuat lagi jurnal yang sengaja dihapus', function (): void {
    ($this->chartOfAccounts)();
    ($this->confirmedDeposit)();
    JournalEntry::query()->firstOrFail()->delete();

    $this->artisan('journal:repost-savings --apply')->assertSuccessful();

    expect(JournalEntry::count())->toBe(0);
});

it('tidak menggandakan setoran saat berkas yang sama diimpor dua kali', function (): void {
    ($this->paymentMethod)($this->cooperative);

    ($this->import)([($this->row)()]);
    $second = ($this->import)([($this->row)()]);

    expect($second->getFailureCount())->toBe(1)
        ->and($second->getErrors()[0]['errors'][0])->toContain('sudah ada')
        ->and(SavingTransaction::count())->toBe(1)
        ->and((float) $this->account->refresh()->balance)->toBe(20000.0);
});

it('tetap menerima baris kembar dalam satu berkas dan baris dengan keterangan berbeda', function (): void {
    ($this->paymentMethod)($this->cooperative);

    $first = ($this->import)([($this->row)(), ($this->row)()]);
    $second = ($this->import)([($this->row)(['deskripsi' => 'Setoran susulan'])]);

    expect($first->getSuccessCount())->toBe(2)
        ->and($second->getSuccessCount())->toBe(1)
        ->and((float) $this->account->refresh()->balance)->toBe(60000.0);
});

it('tidak memakai metode pembayaran milik koperasi lain saat impor', function (): void {
    $foreign = ($this->paymentMethod)($this->otherCooperative, 'qris');
    $own = ($this->paymentMethod)($this->cooperative);
    ($this->paymentMethod)($this->otherCooperative);

    $rejected = ($this->import)([($this->row)(['metode_pembayaran' => 'qris'])]);
    ($this->import)([($this->row)()]);

    expect($rejected->getFailureCount())->toBe(1)
        ->and(SavingTransaction::where('payment_method_id', $foreign->id)->exists())->toBeFalse()
        ->and(SavingTransaction::sole()->payment_method_id)->toBe($own->id);
});
