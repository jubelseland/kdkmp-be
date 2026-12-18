<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\SavingReport;
use App\Filament\Resources\SavingAccounts\Pages\EditSavingAccount;
use App\Filament\Resources\SavingAccounts\SavingAccountResource;
use App\Filament\Resources\SavingObligations\Pages\CreateSavingObligation;
use App\Filament\Resources\SavingObligations\Pages\ListSavingObligations;
use App\Filament\Resources\SavingTransactions\SavingTransactionResource;
use App\Filament\Resources\SavingWithdrawals\Pages\ListSavingWithdrawals;
use App\Filament\Resources\SavingWithdrawals\SavingWithdrawalResource;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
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
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-detail-'.uniqid(),
        'name' => 'Koperasi Detail',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Detail',
        'member_number' => 'M-DETAIL-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->type = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK',
        'minimum_amount' => 75000,
        'is_mandatory' => true,
        'is_withdrawable' => true,
        'is_active' => true,
    ]);

    $this->account = SavingAccount::updateOrCreate(
        ['member_id' => $this->member->id, 'saving_type_id' => $this->type->id],
        ['cooperative_id' => $this->cooperative->id, 'account_number' => 'ACC-DETAIL', 'balance' => 123000, 'total_deposits' => 150000, 'total_withdrawals' => 27000],
    );
    SavingObligation::query()->forceDelete();

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    SavingObligation::creating(fn (SavingObligation $obligation) => $obligation->cooperative_id ??= $this->cooperative->id);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
    Gate::before(fn (): bool => true);
});

it('menampilkan saldo di halaman rekening', function (): void {
    Livewire::test(EditSavingAccount::class, ['record' => $this->account->id])
        ->assertSee('Rp 123.000')
        ->assertSee('Rp 150.000')
        ->assertSee('Rp 27.000');
});

it('menampilkan detail penarikan beserta alasan penolakannya', function (): void {
    $withdrawal = SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->account->id,
        'amount' => 25000,
        'status' => 'rejected',
        'disbursement_method' => 'cash',
        'approval_notes' => 'Berkas belum lengkap',
        'request_date' => now()->toDateString(),
    ]);

    Livewire::test(ListSavingWithdrawals::class)
        ->assertSee('Tunai')
        ->mountAction(TestAction::make('view')->table($withdrawal))
        ->assertMountedActionModalSee('Berkas belum lengkap');
});

it('membuat tagihan simpanan pokok manual dengan nominal terlihat, sekali per anggota', function (): void {
    $data = ['member_id' => $this->member->id, 'saving_type_id' => $this->type->id, 'period_year' => now()->year, 'period_month' => 1];

    Livewire::test(CreateSavingObligation::class)
        ->fillForm($data)
        ->assertSee('Rp 75.000')
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(CreateSavingObligation::class)
        ->fillForm([...$data, 'period_month' => 2])
        ->call('create')
        ->assertHasFormErrors(['saving_type_id']);

    expect(SavingObligation::count())->toBe(1);
});

it('menamai halaman sama dengan menunya', function (): void {
    expect(SavingAccountResource::getPluralModelLabel())->toBe('Rekening Simpanan')
        ->and(SavingTransactionResource::getPluralModelLabel())->toBe('Transaksi Simpanan')
        ->and(SavingWithdrawalResource::getPluralModelLabel())->toBe('Penarikan Simpanan')
        ->and((new SavingReport)->getTitle())->toBe('Rekap Simpanan');
});

it('tidak menawarkan simpan di detail rekening dan memakai istilah Indonesia di tagihan', function (): void {
    // Rekening bersaldo tidak bisa dihapus, jadi menunya kosong dan disembunyikan.
    $this->account->update(['balance' => 0, 'total_deposits' => 0, 'total_withdrawals' => 0]);

    Livewire::test(EditSavingAccount::class, ['record' => $this->account->id])
        ->assertDontSee('Batal')
        ->assertSee('Lainnya');

    Livewire::test(ListSavingObligations::class)
        ->assertSee(['Buat Tagihan Bulanan', 'Tampilkan ke Anggota', 'Tambah Tagihan Manual', 'Belum Ditampilkan'])
        ->assertDontSee('Release');
});
