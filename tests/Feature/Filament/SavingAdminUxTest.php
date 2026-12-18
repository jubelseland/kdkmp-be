<?php

use App\Enums\CooperativeType;
use App\Filament\Navigation\CooperativeMenu;
use App\Filament\Resources\SavingAccounts\Pages\ListSavingAccounts;
use App\Filament\Resources\SavingObligations\Pages\ListSavingObligations;
use App\Filament\Resources\SavingObligations\SavingObligationResource;
use App\Filament\Resources\SavingTransactions\Pages\CreateSavingTransaction;
use App\Filament\Resources\SavingTransactions\Pages\ListSavingTransactions;
use App\Filament\Resources\SavingWithdrawals\Pages\ListSavingWithdrawals;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-ux-'.uniqid(),
        'name' => 'Koperasi UX',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $this->member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Siti Aminah',
        'member_number' => 'M-UX-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKA-UX',
        'minimum_amount' => 10000,
        'is_withdrawable' => true,
        'is_active' => true,
    ]);

    $this->cash = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);
    $this->transfer = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Transfer Bank',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => true,
    ]);

    $this->account = SavingAccount::updateOrCreate(
        ['member_id' => $this->member->id, 'saving_type_id' => $savingType->id],
        ['cooperative_id' => $cooperative->id, 'account_number' => 'ACC-UX-001', 'balance' => 100000, 'total_deposits' => 100000, 'total_withdrawals' => 0],
    );

    $this->cooperative = $cooperative;

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Gate::before(fn (): bool => true);

    $this->makeTransaction = fn (string $status, string $updatedAt = '2026-01-01 10:00:00'): SavingTransaction => tap(SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $this->account->id,
        'payment_method_id' => $this->cash->id,
        'transaction_type' => 'sukarela',
        'amount' => 20000,
        'balance_before' => 0,
        'balance_after' => 0,
        'confirmation_status' => $status,
        'reference_number' => 'TRX'.uniqid(),
        'transaction_date' => now()->toDateString(),
    ]), fn (SavingTransaction $transaction) => SavingTransaction::query()->whereKey($transaction->id)->toBase()->update(['updated_at' => $updatedAt]));
});

it('hanya menampilkan tombol Batalkan pada transaksi terkonfirmasi terakhir di rekeningnya', function (): void {
    $older = ($this->makeTransaction)('confirmed', '2026-01-01 10:00:00');
    $latest = ($this->makeTransaction)('confirmed', '2026-01-02 10:00:00');

    Livewire::test(ListSavingTransactions::class)
        ->set('activeTab', 'confirmed')
        ->assertActionHidden(TestAction::make('cancel')->table($older))
        ->assertActionVisible(TestAction::make('cancel')->table($latest));
});

it('membuka daftar transaksi di tab Menunggu bila ada yang perlu diproses, selain itu di tab Semua', function (): void {
    ($this->makeTransaction)('confirmed');

    expect(Livewire::test(ListSavingTransactions::class)->instance()->getDefaultActiveTab())->toBe('all');

    ($this->makeTransaction)('pending');

    expect(Livewire::test(ListSavingTransactions::class)->instance()->getDefaultActiveTab())->toBe('pending');
});

it('membuka daftar penarikan di tab Menunggu Persetujuan bila ada permintaan', function (): void {
    $bank = MemberBankAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'bank_name' => 'BRI',
        'account_number' => '123',
        'account_holder_name' => 'Siti Aminah',
        'is_active' => true,
        'is_primary' => true,
    ]);

    $withdrawal = fn (string $status): SavingWithdrawal => SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->account->id,
        'member_bank_account_id' => $bank->id,
        'amount' => 25000,
        'status' => $status,
        'request_date' => now()->toDateString(),
    ]);

    $withdrawal('disbursed');
    expect(Livewire::test(ListSavingWithdrawals::class)->instance()->getDefaultActiveTab())->toBe('all');

    $withdrawal('requested');
    expect(Livewire::test(ListSavingWithdrawals::class)->instance()->getDefaultActiveTab())->toBe('requested');
});

it('menampilkan bukti transfer hanya untuk metode non-tunai atau yang mewajibkan bukti', function (): void {
    Livewire::test(CreateSavingTransaction::class)
        ->assertFormFieldHidden('transfer_proof')
        ->fillForm(['payment_method_id' => $this->cash->id])
        ->assertFormFieldHidden('transfer_proof')
        ->fillForm(['payment_method_id' => $this->transfer->id])
        ->assertFormFieldVisible('transfer_proof');
});

it('mencari rekening dari server lewat nama anggota atau nomor rekening', function (): void {
    Livewire::test(CreateSavingTransaction::class)
        ->fillForm(['transaction_type' => 'sukarela'])
        ->assertFormFieldExists('saving_account_id', function (Select $field): bool {
            $byName = $field->getSearchResults('Siti');
            $byNumber = $field->getSearchResults('ACC-UX-001');
            $miss = $field->getSearchResults('tidak-ada');

            return count($byName) === 1 && count($byNumber) === 1 && $miss === []
                && str_contains(array_values($byName)[0], 'Siti Aminah');
        });
});

it('menolak tanggal transaksi di masa depan', function (): void {
    Livewire::test(CreateSavingTransaction::class)
        ->fillForm([
            'transaction_type' => 'sukarela',
            'saving_account_id' => $this->account->id,
            'transaction_date' => now()->addDays(3)->toDateString(),
            'amount' => 20000,
            'payment_method_id' => $this->cash->id,
        ])
        ->call('create')
        ->assertHasFormErrors(['transaction_date']);

    expect(SavingTransaction::count())->toBe(0);
});

it('menyaring transaksi lewat satu filter tanggal dengan pilihan cepat dan rentang sendiri', function (): void {
    $today = ($this->makeTransaction)('confirmed');
    $old = ($this->makeTransaction)('confirmed');
    $old->update(['transaction_date' => now()->subMonths(2)->toDateString()]);

    Livewire::test(ListSavingTransactions::class)
        ->set('activeTab', 'all')
        ->filterTable('transaction_date', ['period' => 'today'])
        ->assertCanSeeTableRecords([$today])
        ->assertCanNotSeeTableRecords([$old])
        ->filterTable('transaction_date', ['period' => 'custom', 'transaction_from' => now()->subMonths(3)->toDateString(), 'transaction_until' => now()->subMonth()->toDateString()])
        ->assertCanSeeTableRecords([$old])
        ->assertCanNotSeeTableRecords([$today]);
});

it('mengirim satu notifikasi ringkasan saat setujui massal sebagian gagal', function (): void {
    $tooLarge = fn (): SavingTransaction => tap(($this->makeTransaction)('pending'), fn (SavingTransaction $transaction) => $transaction->update(['transaction_type' => 'penarikan', 'amount' => 900000]));

    $failingOne = $tooLarge();
    $failingTwo = $tooLarge();
    $ok = ($this->makeTransaction)('pending');

    Livewire::test(ListSavingTransactions::class)
        ->selectTableRecords([$failingOne->id, $failingTwo->id, $ok->id])
        ->callAction(TestAction::make('bulk_approve')->table()->bulk())
        // Judul berisi jumlah kegagalan: satu ringkasan, bukan satu notifikasi per transaksi gagal.
        ->assertNotified('Gagal Menyetujui: 2 transaksi');

    expect($ok->fresh()->confirmation_status)->toBe('confirmed')
        ->and($failingOne->fresh()->confirmation_status)->toBe('pending')
        ->and($failingTwo->fresh()->confirmation_status)->toBe('pending');
});

it('menyaring kewajiban simpanan per anggota dan tahun dari data yang ada', function (): void {
    $other = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Budi Lain',
        'member_number' => 'M-UX-2',
        'membership_status' => 'active',
        'phone' => '081200000099',
    ]);

    $obligation = fn (Member $member, int $year): SavingObligation => SavingObligation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $this->account->saving_type_id,
        'period_year' => $year,
        'period_month' => 1,
        'obligated_amount' => 20000,
        'paid_amount' => 0,
        'remaining_amount' => 20000,
        'status' => 'pending',
        'is_release' => true,
    ]);

    $siti2025 = $obligation($this->member, 2025);
    $budi2030 = $obligation($other, 2030);

    Livewire::test(ListSavingObligations::class)
        ->set('activeTab', 'all')
        ->assertTableFilterExists('member_id')
        ->filterTable('member_id', $this->member->id)
        ->assertCanSeeTableRecords([$siti2025])
        ->assertCanNotSeeTableRecords([$budi2030])
        ->removeTableFilters()
        ->filterTable('period_year', [2030])
        ->assertCanSeeTableRecords([$budi2030])
        ->assertCanNotSeeTableRecords([$siti2025]);
});

it('menyembunyikan kolom rincian penarikan secara bawaan tetapi tetap bisa ditampilkan', function (): void {
    $table = Livewire::test(ListSavingWithdrawals::class)->instance()->getTable();

    foreach (['approvedBy.name', 'disbursedBy.name', 'approval_date', 'disbursement_date', 'reason'] as $column) {
        expect($table->getColumn($column)->isToggledHiddenByDefault())->toBeTrue();
    }

    expect($table->getColumn('request_date')->isToggledHiddenByDefault())->toBeFalse();
});

it('hanya memberi tab pada jenis simpanan nonaktif yang masih punya rekening', function (): void {
    $emptyInactive = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Lama Kosong',
        'code' => 'LAMA-KOSONG',
        'minimum_amount' => 0,
        'is_active' => false,
    ]);
    $usedInactive = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Lama Terpakai',
        'code' => 'LAMA-PAKAI',
        'minimum_amount' => 0,
        'is_active' => false,
    ]);
    SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $usedInactive->id,
        'account_number' => 'ACC-LAMA-1',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $tabs = Livewire::test(ListSavingAccounts::class)->instance()->getTabs();

    expect($tabs)->not->toHaveKey('type_'.$emptyInactive->id)
        ->and($tabs['type_'.$usedInactive->id]->getLabel())->toBe('Simpanan Lama Terpakai (nonaktif)')
        ->and($tabs)->toHaveKey('type_'.$this->account->saving_type_id);
});

it('menampilkan saldo dan tujuan pada konfirmasi setujui penarikan', function (): void {
    $withdrawal = SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->account->id,
        'amount' => 25000,
        'status' => 'requested',
        'request_date' => now()->toDateString(),
    ]);

    $component = Livewire::test(ListSavingWithdrawals::class)
        ->mountAction(TestAction::make('approve')->table($withdrawal));

    $description = (string) $component->instance()->getMountedAction()->getModalDescription();

    expect($description)->toContain('Siti Aminah')
        ->and($description)->toContain('Rp 25.000')
        ->and($description)->toContain('Saldo yang bisa ditarik saat ini Rp 100.000')
        ->and($description)->toContain('Tujuan: tunai');
});

it('memakai istilah Tagihan Simpanan untuk menu kewajiban dan Menunggu Persetujuan untuk penarikan', function (): void {
    expect(SavingObligationResource::getNavigationLabel())->toBe('Tagihan Simpanan')
        ->and(collect(CooperativeMenu::items()['Simpanan'])->values()->all())->toContain('Tagihan Simpanan')
        ->not->toContain('Simpanan Wajib & Pokok');
});
