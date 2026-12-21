<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\MemberReceivablePayments\Pages\ListMemberReceivablePayments;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Filament\Resources\MemberReceivables\Pages\ListMemberReceivables;
use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberReceivable;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\MemberCreditService;
use App\Support\PermissionTeam;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

/**
 * Hak akses dan batas koperasi di modul Piutang Anggota, tanpa Gate::before: izin sungguhan lewat peran.
 */
beforeEach(function () {
    $this->cooperative = Cooperative::create(['name' => 'Koperasi Izin', 'slug' => 'koperasi-izin', 'status' => 'active', 'type' => CooperativeType::KDKMP]);
    $store = Store::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Toko Izin', 'slug' => 'toko-izin', 'is_active' => true, 'is_official' => true]);
    $credit = PaymentMethod::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Kredit anggota', 'type' => PaymentMethod::TYPE_MEMBER_CREDIT, 'is_active' => true]);
    $this->member = Member::create(['cooperative_id' => $this->cooperative->id, 'full_name' => 'Siti Izin', 'member_number' => 'I-001', 'membership_status' => 'active', 'phone' => '081200000077']);

    $seller = User::factory()->ops()->create();
    $this->actingAs($seller);
    $service = app(MemberCreditService::class);
    $service->setLimit($this->member, 500000, $seller, 'Awal');

    $this->transaction = PosTransaction::create([
        'cooperative_id' => $this->cooperative->id, 'store_id' => $store->id, 'member_id' => $this->member->id,
        'payment_method_id' => $credit->id, 'subtotal' => 100000, 'total_amount' => 100000, 'cash_received' => 0,
        'change_amount' => 0, 'status' => 'completed', 'transaction_date' => now()->subMonths(2),
    ]);
    $this->receivable = DB::transaction(fn () => $service->recordCreditSale($this->transaction, $seller));
});

function receivableUserWith(array $permissions): User
{
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    $role = Role::findOrCreate('peran-'.uniqid(), 'web');
    $role->givePermissionTo(array_map(fn (string $name) => Permission::findOrCreate($name, 'web'), $permissions));

    $user = User::factory()->create(['cooperative_id' => test()->cooperative->id]);
    PermissionTeam::syncUserRoles($user, [$role->id]);

    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant(test()->cooperative, isQuiet: true);
    PermissionTeam::syncFromFilament();
    // Di request sungguhan, middleware panel memasang pembatas tenant ini.
    MemberReceivableResource::registerTenancyModelGlobalScope(Filament::getPanel('admin'));

    return $user;
}

function receivableTransactionColumnUrl(): ?string
{
    return Livewire::test(ListMemberReceivables::class)->loadTable()
        ->instance()->getTable()->getColumn('posTransaction.transaction_number')
        ->record(test()->receivable->refresh()->load('posTransaction'))
        ->getUrl();
}

it('menautkan nomor transaksi ke detail POS hanya untuk pengguna yang berhak melihat transaksi kasir', function () {
    receivableUserWith([MemberCreditService::PERMISSION_VIEW_REPORT, 'View:PosTransaction', 'ViewAny:PosTransaction']);

    expect(receivableTransactionColumnUrl())
        ->toBe(PosTransactionResource::getUrl('view', ['record' => $this->transaction->id, 'tenant' => $this->cooperative, 'dari' => 'piutang'], panel: 'admin'));
});

it('tidak menautkan nomor transaksi bagi pengguna tanpa izin melihat transaksi kasir', function () {
    receivableUserWith([MemberCreditService::PERMISSION_VIEW_REPORT]);

    expect(receivableTransactionColumnUrl())->toBeNull();
});

it('menampilkan Terima pelunasan hanya untuk pengguna dengan izin menerima pelunasan', function () {
    receivableUserWith([MemberCreditService::PERMISSION_VIEW_REPORT]);

    Livewire::test(ListMemberReceivables::class)->assertActionHidden('receiveCreditPayment');
    Livewire::test(ListMemberReceivablePayments::class)->assertActionHidden('receiveCreditPayment');

    receivableUserWith([MemberCreditService::PERMISSION_RECEIVE_PAYMENT]);

    Livewire::test(ListMemberReceivables::class)->assertActionVisible('receiveCreditPayment');
    Livewire::test(ListMemberReceivablePayments::class)->assertActionVisible('receiveCreditPayment');
});

it('tidak menampilkan tagihan koperasi lain di tabel', function () {
    $other = Cooperative::create(['name' => 'Koperasi Lain Izin', 'slug' => 'koperasi-lain-izin', 'status' => 'active', 'type' => CooperativeType::KDKMP]);
    $foreignMember = Member::create(['cooperative_id' => $other->id, 'full_name' => 'Orang Asing', 'membership_status' => 'active', 'phone' => '081200000078']);
    $otherStore = Store::create(['cooperative_id' => $other->id, 'name' => 'Toko Lain', 'slug' => 'toko-lain-izin', 'is_active' => true, 'is_official' => true]);
    $otherTransaction = PosTransaction::create([
        'cooperative_id' => $other->id, 'store_id' => $otherStore->id, 'payment_method_id' => $this->transaction->payment_method_id,
        'subtotal' => 5000, 'total_amount' => 5000, 'cash_received' => 0, 'change_amount' => 0, 'status' => 'completed', 'transaction_date' => now(),
    ]);
    $foreign = MemberReceivable::create([
        'cooperative_id' => $other->id, 'member_id' => $foreignMember->id, 'pos_transaction_id' => $otherTransaction->id,
        'transaction_date' => now()->toDateString(), 'due_date' => now()->addMonth()->toDateString(), 'amount' => 5000, 'paid_amount' => 0, 'outstanding_amount' => 5000, 'status' => 'open',
    ]);

    receivableUserWith([MemberCreditService::PERMISSION_VIEW_REPORT]);

    Livewire::test(ListMemberReceivables::class)->loadTable()
        ->assertCanSeeTableRecords([$this->receivable])
        ->assertCanNotSeeTableRecords([$foreign]);
});
