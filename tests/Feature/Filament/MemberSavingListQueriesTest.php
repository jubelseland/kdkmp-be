<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Filament\Resources\Members\Widgets\StatsMember;
use App\Filament\Resources\SavingAccounts\Pages\ListSavingAccounts;
use App\Filament\Resources\SavingAccounts\Widgets\SavingAccounts as SavingAccountsWidget;
use App\Filament\Resources\SavingTransactions\Pages\ListSavingTransactions;
use App\Filament\Resources\SavingTransactions\Widgets\SavingTransactionWidget;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @return array{cooperative: Cooperative, members: array<int, Member>, types: array<int, SavingType>}
 */
function memberSavingListFixture(): array
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Daftar',
        'slug' => 'koperasi-daftar-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $newMember = fn (string $suffix, string $gender, string $status): Member => Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567'.$suffix,
        'full_name' => "Anggota {$suffix}",
        'gender' => $gender,
        'phone' => '0812345'.$suffix,
        'membership_status' => $status,
        'join_date' => '2026-01-15',
    ]);

    $members = [
        $newMember('000001', 'male', 'active'),
        $newMember('000002', 'male', 'active'),
        $newMember('000003', 'female', 'active'),
        $newMember('000004', 'female', 'pending'),
        $newMember('000005', 'male', 'resigned'),
    ];

    $newType = fn (string $name, string $code): SavingType => SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => $name,
        'code' => $code,
        'minimum_amount' => 10000,
        'is_active' => true,
    ]);

    $types = [$newType('Simpanan Pokok', 'simpanan-pokok'), $newType('Simpanan Wajib', 'simpanan-wajib')];

    Gate::before(fn (): bool => true);
    test()->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    return compact('cooperative', 'members', 'types');
}

/**
 * Jumlah query yang menyentuh tabel tertentu selama $callback berjalan.
 */
function queriesOn(string $table, Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();

    return collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], "from `{$table}`"))->count();
}

it('menghitung badge tab dan statistik Data Anggota dengan satu query masing-masing', function () {
    memberSavingListFixture();

    $page = Livewire::test(ListMembers::class)->instance();

    $tabs = null;
    expect(queriesOn('members', function () use ($page, &$tabs): void {
        $tabs = $page->getTabs();
    }))->toBe(1);

    expect($tabs['all']->getBadge())->toBe('5')
        ->and($tabs['active']->getBadge())->toBe('3')
        ->and($tabs['pending']->getBadge())->toBe('1')
        ->and($tabs['resigned']->getBadge())->toBe('1')
        ->and($tabs['inactive']->getBadge())->toBe('0')
        ->and($tabs['suspended']->getBadge())->toBe('0');

    $stats = null;
    expect(queriesOn('members', function () use (&$stats): void {
        $stats = Livewire::test(StatsMember::class);
    }))->toBe(1);

    $stats->assertSee('Total Anggota Aktif')->assertSeeInOrder(['3', 'Laki-laki', '2', 'Perempuan', '1']);
});

it('menghitung badge tab dan statistik Rekening Simpanan tanpa query per jenis', function () {
    ['members' => $members, 'types' => $types] = memberSavingListFixture();

    $members[0]->createSavingAccount($types[0]);
    $members[1]->createSavingAccount($types[0]);
    $members[0]->createSavingAccount($types[1]);

    $page = Livewire::test(ListSavingAccounts::class)->instance();

    $tabs = null;
    expect(queriesOn('saving_accounts', function () use ($page, &$tabs): void {
        $tabs = $page->getTabs();
    }))->toBe(1);

    expect($tabs['all']->getBadge())->toBe('3')
        ->and($tabs['type_'.$types[0]->id]->getBadge())->toBe('2')
        ->and($tabs['type_'.$types[1]->id]->getBadge())->toBe('1');

    expect(queriesOn('saving_accounts', fn () => Livewire::test(SavingAccountsWidget::class)))->toBe(1);
});

it('menghitung badge tab dan statistik Transaksi Simpanan dengan satu query masing-masing', function () {
    ['cooperative' => $cooperative, 'members' => $members, 'types' => $types] = memberSavingListFixture();

    $paymentMethod = PaymentMethod::create(['cooperative_id' => $cooperative->id, 'name' => 'Transfer Test', 'type' => 'bank_transfer', 'is_active' => true, 'requires_proof' => false]);
    $account = $members[0]->createSavingAccount($types[0]);

    $transaction = fn (string $reference, string $type, int $amount, string $status): SavingTransaction => SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $account->id,
        'payment_method_id' => $paymentMethod->id,
        'transaction_type' => $type,
        'amount' => $amount,
        'balance_before' => 0,
        'balance_after' => 0,
        'confirmation_status' => $status,
        'reference_number' => $reference,
        'transaction_date' => now()->toDateString(),
    ]);

    $transaction('TRX-1', 'pokok', 20_000, 'confirmed');
    $transaction('TRX-2', 'sukarela', 30_000, 'confirmed');
    $transaction('TRX-3', 'penarikan', 5_000, 'confirmed');
    $transaction('TRX-4', 'wajib', 99_000, 'pending');
    $transaction('TRX-5', 'wajib', 77_000, 'rejected');

    $page = Livewire::test(ListSavingTransactions::class)->instance();

    $tabs = null;
    expect(queriesOn('saving_transactions', function () use ($page, &$tabs): void {
        $tabs = $page->getTabs();
    }))->toBeLessThanOrEqual(1); // hitungan dipakai bersama dengan penentuan tab awal

    expect($tabs['all']->getBadge())->toBe('5')
        ->and($tabs['confirmed']->getBadge())->toBe('3')
        ->and($tabs['pending']->getBadge())->toBe('1')
        ->and($tabs['rejected']->getBadge())->toBe('1')
        ->and($tabs['cancelled']->getBadge())->toBe('0');

    $widget = null;
    expect(queriesOn('saving_transactions', function () use (&$widget): void {
        $widget = Livewire::test(SavingTransactionWidget::class);
    }))->toBe(2); // agregat kartu, ditambah hitungan badge tab saat halaman tabel dibentuk

    // Hanya yang terkonfirmasi: 3 transaksi, setoran 50.000, penarikan 5.000; pending 1.
    $widget->assertSeeInOrder(['Total Transaksi', '3', 'Total Setoran', 'Rp 50.000', 'Total Penarikan', 'Rp 5.000', 'Menunggu Persetujuan', '1']);
});

it('tidak menyediakan aksi hapus massal pada tabel anggota, rekening, dan transaksi simpanan', function () {
    memberSavingListFixture();

    $bulkActions = fn (string $page): array => array_keys(Livewire::test($page)->instance()->getTable()->getFlatBulkActions());

    expect($bulkActions(ListMembers::class))->toBe(['bulk_approve', 'bulk_reject'])
        ->and($bulkActions(ListSavingAccounts::class))->toBe([])
        ->and($bulkActions(ListSavingTransactions::class))->toBe(['bulk_approve', 'bulk_reject']);
});

it('menampilkan tab dan kolom ringkas pada Data Anggota', function () {
    memberSavingListFixture();

    $page = Livewire::test(ListMembers::class)
        ->assertSee(['Menunggu', 'Aktif', 'Tidak aktif', 'Ditangguhkan', 'Keluar'])
        ->assertDontSee('Anggota menunggu persetujuan')
        ->assertTableColumnExists('full_name')
        ->assertTableColumnDoesNotExist('member_number')
        ->assertTableColumnDoesNotExist('user.email');

    expect(collect($page->instance()->getTable()->getFlatBulkActions())->keys()->all())->not->toContain('delete');
});

it('menampilkan daftar transaksi simpanan tanpa query tambahan per baris', function () {
    ['cooperative' => $cooperative, 'members' => $members, 'types' => $types] = memberSavingListFixture();

    $paymentMethod = PaymentMethod::create(['cooperative_id' => $cooperative->id, 'name' => 'Transfer Test', 'type' => 'bank_transfer', 'is_active' => true, 'requires_proof' => false]);

    foreach ([0, 1, 2] as $i) {
        $account = $members[$i]->createSavingAccount($types[$i % 2]);

        SavingTransaction::create([
            'cooperative_id' => $cooperative->id,
            'saving_account_id' => $account->id,
            'payment_method_id' => $paymentMethod->id,
            'transaction_type' => 'pokok',
            'amount' => 10_000,
            'balance_before' => 0,
            'balance_after' => 0,
            'confirmation_status' => $i === 2 ? 'rejected' : 'confirmed',
            'rejection_reason' => $i === 2 ? 'Bukti transfer tidak jelas' : null,
            'reference_number' => "TRX-ROW-{$i}",
            'transaction_date' => now()->toDateString(),
        ]);
    }

    $component = null;
    $savingTypeQueries = queriesOn('saving_types', function () use (&$component): void {
        $component = Livewire::test(ListSavingTransactions::class);
    });

    // Jenis simpanan tidak dimuat per baris: satu untuk tabel, satu untuk menentukan tombol jasa tampil.
    expect($savingTypeQueries)->toBeLessThanOrEqual(2);

    $component->assertSee(['Anggota 000001', 'Simpanan Pokok', 'Bukti transfer tidak jelas']);
});

it('mencari anggota lewat nama, nomor telepon, dan email akun', function () {
    ['members' => $members, 'cooperative' => $cooperative] = memberSavingListFixture();

    $account = User::factory()->create(['cooperative_id' => $cooperative->id, 'email' => 'ketua.unik@koperasi.test']);
    $members[2]->update(['user_id' => $account->id]);

    Livewire::test(ListMembers::class)
        ->searchTable('Anggota 000001')
        ->assertCanSeeTableRecords([$members[0]])
        ->assertCanNotSeeTableRecords([$members[1], $members[2]])
        ->searchTable($members[1]->phone)
        ->assertCanSeeTableRecords([$members[1]])
        ->assertCanNotSeeTableRecords([$members[0]])
        ->searchTable('ketua.unik')
        ->assertCanSeeTableRecords([$members[2]])
        ->assertCanNotSeeTableRecords([$members[0], $members[1]]);
});

it('mencari transaksi simpanan lewat nomor referensi, nama anggota, dan nomor rekening', function () {
    ['cooperative' => $cooperative, 'members' => $members, 'types' => $types] = memberSavingListFixture();

    $paymentMethod = PaymentMethod::create(['cooperative_id' => $cooperative->id, 'name' => 'Transfer Test', 'type' => 'bank_transfer', 'is_active' => true, 'requires_proof' => false]);

    $transactions = collect([0, 1, 2])->map(function (int $i) use ($cooperative, $members, $types, $paymentMethod): SavingTransaction {
        $account = $members[$i]->createSavingAccount($types[0]);

        return SavingTransaction::create([
            'cooperative_id' => $cooperative->id,
            'saving_account_id' => $account->id,
            'payment_method_id' => $paymentMethod->id,
            'transaction_type' => 'pokok',
            'amount' => 10_000,
            'balance_before' => 0,
            'balance_after' => 0,
            'confirmation_status' => 'confirmed',
            'reference_number' => "REF-CARI-{$i}",
            'transaction_date' => now()->toDateString(),
        ]);
    });

    $accountNumber = $transactions[1]->savingAccount->account_number;

    Livewire::test(ListSavingTransactions::class)
        ->searchTable('REF-CARI-0')
        ->assertCanSeeTableRecords([$transactions[0]])
        ->assertCanNotSeeTableRecords([$transactions[1], $transactions[2]])
        ->searchTable('Anggota 000003')
        ->assertCanSeeTableRecords([$transactions[2]])
        ->assertCanNotSeeTableRecords([$transactions[0], $transactions[1]])
        ->searchTable($accountNumber)
        ->assertCanSeeTableRecords([$transactions[1]])
        ->assertCanNotSeeTableRecords([$transactions[0], $transactions[2]]);
});

it('menyediakan indeks untuk urutan terbaru dan agregat daftar transaksi simpanan', function () {
    $indexes = collect(DB::select('SHOW INDEX FROM saving_transactions'))->groupBy('Key_name');

    expect($indexes['idx_saving_trans_coop_created']->pluck('Column_name')->all())
        ->toBe(['cooperative_id', 'created_at', 'id'])
        ->and($indexes['idx_saving_trans_coop_status_cover']->pluck('Column_name')->all())
        ->toBe(['cooperative_id', 'confirmation_status', 'deleted_at', 'transaction_type', 'amount']);
});
