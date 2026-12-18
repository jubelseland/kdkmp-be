<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\SavingTransactions\Pages\ListSavingTransactions;
use App\Filament\Resources\SavingTransactions\Widgets\SavingTransactionWidget;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-kartu-'.uniqid(),
        'name' => 'Koperasi Kartu',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);
    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Kartu',
        'member_number' => 'M-KARTU-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);
    $type = SavingType::create(['cooperative_id' => $cooperative->id, 'name' => 'Simpanan Pokok', 'code' => 'POKOK', 'minimum_amount' => 1000, 'is_active' => true]);
    $account = SavingAccount::updateOrCreate(
        ['member_id' => $member->id, 'saving_type_id' => $type->id],
        ['cooperative_id' => $cooperative->id, 'account_number' => 'ACC-KARTU', 'balance' => 0, 'total_deposits' => 0, 'total_withdrawals' => 0],
    );
    $method = PaymentMethod::create(['cooperative_id' => $cooperative->id, 'name' => 'Tunai', 'type' => 'cash', 'is_active' => true]);

    foreach ([['pokok', 11000, 'confirmed'], ['penarikan', 3000, 'confirmed'], ['pokok', 7000, 'pending']] as $i => [$transactionType, $amount, $status]) {
        SavingTransaction::create([
            'cooperative_id' => $cooperative->id,
            'saving_account_id' => $account->id,
            'payment_method_id' => $method->id,
            'transaction_type' => $transactionType,
            'amount' => $amount,
            'balance_before' => 0,
            'balance_after' => 0,
            'confirmation_status' => $status,
            'reference_number' => 'TRX-KARTU-'.$i,
            'transaction_date' => now(),
        ]);
    }

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Gate::before(fn (): bool => true);
});

it('mengikuti filter dan pencarian tabel', function (array $props, array $expected): void {
    Livewire::test(SavingTransactionWidget::class, $props)->assertSeeInOrder($expected);
})->with([
    'tanpa filter' => [[], ['Total Transaksi', '2', 'Rp 11.000', 'Rp 3.000', 'Menunggu Persetujuan', '1']],
    'filter jenis' => [['tableFilters' => ['transaction_type' => ['values' => ['penarikan']]]], ['Total Transaksi', '1', 'Rp 0', 'Rp 3.000', 'Menunggu Persetujuan', '0']],
    'pencarian' => [['tableSearch' => 'tidak-ada'], ['Total Transaksi', '0', 'Rp 0', 'Rp 0', 'Menunggu Persetujuan', '0']],
    'tab status diabaikan' => [['activeTab' => 'rejected'], ['Total Transaksi', '2', 'Rp 11.000', 'Rp 3.000', 'Menunggu Persetujuan', '1']],
]);

it('tetap tampil di halaman daftar transaksi', function (): void {
    Livewire::test(ListSavingTransactions::class)->assertSuccessful();
});

it('menandai angka yang sedang disaring', function (array $props, bool $filtered): void {
    $widget = Livewire::test(SavingTransactionWidget::class, $props);

    $filtered ? $widget->assertSee('sesuai filter') : $widget->assertDontSee('sesuai filter');
})->with([
    'tanpa filter' => [[], false],
    'tab status saja' => [['activeTab' => 'pending'], false],
    'filter jenis' => [['tableFilters' => ['transaction_type' => ['values' => ['penarikan']]]], true],
    'pencarian' => [['tableSearch' => 'TRX'], true],
]);
