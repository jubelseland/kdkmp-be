<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\MemberReceivablePayments\MemberReceivablePaymentResource;
use App\Filament\Resources\MemberReceivablePayments\Pages\ListMemberReceivablePayments;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Filament\Resources\MemberReceivables\Pages\ListMemberReceivables;
use App\Filament\Resources\MemberReceivables\Pages\ManageCreditLimits;
use App\Filament\Resources\MemberReceivables\Pages\ManagePayrollDeductions;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberCreditLimitChange;
use App\Models\MemberCreditPayrollBatch;
use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\Store;
use App\Models\User;
use App\Policies\MemberReceivablePaymentPolicy;
use App\Policies\MemberReceivablePolicy;
use App\Services\MemberCreditService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Piutang',
        'slug' => 'koperasi-piutang',
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
    $store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Piutang',
        'slug' => 'toko-piutang',
        'is_active' => true,
        'is_official' => true,
    ]);
    $credit = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Kredit anggota',
        'type' => PaymentMethod::TYPE_MEMBER_CREDIT,
        'is_active' => true,
    ]);
    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Budi Berutang',
        'member_number' => 'B-001',
        'membership_status' => 'active',
        'phone' => '081200000002',
    ]);

    Gate::before(fn () => true);
    $this->manager = User::factory()->ops()->create(['name' => 'Bendahara Piutang']);
    $this->actingAs($this->manager);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    MemberReceivableResource::registerTenancyModelGlobalScope(Filament::getPanel('admin'));
    MemberReceivablePaymentResource::registerTenancyModelGlobalScope(Filament::getPanel('admin'));

    $service = app(MemberCreditService::class);
    $service->setLimit($this->member, 500000, $this->manager, 'Awal');

    $transaction = PosTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $store->id,
        'member_id' => $this->member->id,
        'payment_method_id' => $credit->id,
        'subtotal' => 200000,
        'total_amount' => 200000,
        'cash_received' => 0,
        'change_amount' => 0,
        'status' => 'completed',
        'transaction_date' => now()->subMonths(3),
    ]);
    $this->receivable = DB::transaction(fn () => $service->recordCreditSale($transaction, $this->manager));
});

it('membuka semua layar piutang anggota', function (string $page, array $params, string $see) {
    $this->withoutVite()
        ->get(MemberReceivableResource::getUrl($page, ['tenant' => $this->cooperative, ...array_map(fn ($value) => $value === 'member' ? test()->member->id : ($value === 'record' ? test()->receivable->id : $value), $params)], panel: 'admin'))
        ->assertOk()
        ->assertSee($see);
})->with([
    // Tabel daftar dimuat tertunda (deferred), jadi isinya tidak ada di HTML awal.
    'daftar tagihan' => ['index', [], 'Terima pelunasan'],
    'detail tagihan' => ['view', ['record' => 'record'], 'Budi Berutang'],
    'limit anggota' => ['limits', [], 'Limit Kredit Anggota'],
    'umur piutang' => ['aging', [], 'Umur Piutang Anggota'],
    'kartu piutang' => ['card', ['member' => 'member'], 'Budi Berutang'],
]);

it('menampilkan tunggakan lebih dari 60 hari di umur piutang', function () {
    $this->withoutVite()
        ->get(MemberReceivableResource::getUrl('aging', ['tenant' => $this->cooperative], panel: 'admin'))
        ->assertOk()
        ->assertSee('200.000');

    expect($this->receivable->refresh()->isOverdue())->toBeTrue();
});

it('menerima pelunasan dari daftar tagihan', function () {
    Livewire::test(ListMemberReceivables::class)
        ->callAction('receiveCreditPayment', [
            'member_id' => $this->member->id,
            'amount' => 75000,
            'method' => MemberReceivablePayment::METHOD_CASH,
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Pembayaran diterima');

    expect((float) $this->receivable->refresh()->outstanding_amount)->toBe(125000.0);

    $this->withoutVite()
        ->get(MemberReceivablePaymentResource::getUrl('index', ['tenant' => $this->cooperative], panel: 'admin'))
        ->assertOk();

    Livewire::test(ListMemberReceivablePayments::class)
        ->loadTable()
        ->assertCanSeeTableRecords(MemberReceivablePayment::all());
});

it('mengubah limit dengan alasan tercatat', function () {
    Livewire::test(ManageCreditLimits::class)
        ->callAction(TestAction::make('setLimit')->table($this->member), ['credit_limit' => 750000, 'reason' => 'Naik kelas'])
        ->assertHasNoActionErrors();

    expect((float) $this->member->refresh()->credit_limit)->toBe(750000.0)
        ->and(MemberCreditLimitChange::latest('id')->first()->reason)->toBe('Naik kelas');
});

it('membatalkan pelunasan dengan alasan', function () {
    $payment = app(MemberCreditService::class)->receivePayment($this->member, 50000, MemberReceivablePayment::METHOD_CASH, $this->manager);

    Livewire::test(ListMemberReceivablePayments::class)
        ->callAction(TestAction::make('cancelPayment')->table($payment), ['reason' => 'Salah input'])
        ->assertHasNoActionErrors();

    expect($payment->refresh()->status)->toBe(MemberReceivablePayment::STATUS_CANCELLED)
        ->and((float) $this->receivable->refresh()->outstanding_amount)->toBe(200000.0);
});

it('tidak menyediakan aksi hapus untuk tagihan', function () {
    $user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    expect(app(MemberReceivablePolicy::class)->delete($user, $this->receivable))->toBeFalse()
        ->and(app(MemberReceivablePaymentPolicy::class)->deleteAny($user))->toBeFalse();
    expect(MemberReceivable::count())->toBe(1);
});

it('tidak membuka kartu piutang anggota koperasi lain', function () {
    $other = Cooperative::create(['name' => 'Koperasi Asing', 'slug' => 'koperasi-asing', 'status' => 'active', 'type' => CooperativeType::KDKMP]);
    $foreign = Member::create(['cooperative_id' => $other->id, 'full_name' => 'Orang Asing', 'membership_status' => 'active', 'phone' => '081200000009']);

    $this->withoutVite()
        ->get(MemberReceivableResource::getUrl('card', ['tenant' => $this->cooperative, 'member' => $foreign->id], panel: 'admin'))
        ->assertNotFound();
});

it('mencatat persetujuan potong simpanan dan saldo minimal dari halaman limit', function () {
    Livewire::test(ManageCreditLimits::class)
        ->callAction('minimumSavings', ['minimum' => 150000])
        ->assertHasNoActionErrors()
        ->callAction(TestAction::make('recordConsent')->table($this->member), ['reference' => 'Formulir PS-001/2026', 'consent_date' => now()->toDateString()])
        ->assertHasNoActionErrors();

    $service = app(MemberCreditService::class);
    expect($service->minimumSavingsBalance($this->cooperative->id))->toBe(150000.0)
        ->and($service->activeConsent($this->member->id)->reference)->toBe('Formulir PS-001/2026');

    Livewire::test(ManageCreditLimits::class)
        ->callAction(TestAction::make('revokeConsent')->table($this->member), ['reason' => 'Anggota menarik persetujuan'])
        ->assertHasNoActionErrors();

    expect($service->activeConsent($this->member->id))->toBeNull();
});

it('menolak pelunasan potong simpanan dari form tanpa persetujuan', function () {
    Livewire::test(ListMemberReceivables::class)
        ->callAction('receiveCreditPayment', [
            'member_id' => $this->member->id,
            'amount' => 10000,
            'method' => MemberReceivablePayment::METHOD_SAVING_DEDUCTION,
        ])
        ->assertNotified('Pembayaran tidak dicatat');

    expect(MemberReceivablePayment::count())->toBe(0);
});

it('membuat daftar potong gaji dari panel, lalu membatalkannya', function () {
    $this->receivable->forceFill(['due_date' => now()->subDay()->toDateString()])->save();

    $this->withoutVite()
        ->get(MemberReceivableResource::getUrl('payroll', ['tenant' => $this->cooperative], panel: 'admin'))
        ->assertOk();

    Livewire::test(ManagePayrollDeductions::class)
        ->callAction('createBatch', ['employer_name' => 'Dinas Pendidikan', 'due_until' => now()->toDateString()])
        ->assertHasNoActionErrors();

    $batch = MemberCreditPayrollBatch::sole();
    expect($batch->employer_name)->toBe('Dinas Pendidikan')
        ->and($batch->items)->toHaveCount(1);

    Livewire::test(ManagePayrollDeductions::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$batch])
        ->callAction(TestAction::make('cancelBatch')->table($batch), ['reason' => 'Uji batal'])
        ->assertHasNoActionErrors();

    expect($batch->refresh()->status)->toBe(MemberCreditPayrollBatch::STATUS_CANCELLED);
});
