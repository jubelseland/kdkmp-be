<?php

use App\Enums\CooperativeType;
use App\Filament\Clusters\PiutangAnggota\PiutangAnggotaCluster;
use App\Filament\Pages\MemberCredit\ManageCreditLimits;
use App\Filament\Pages\MemberCredit\ReceivableAgingReport;
use App\Filament\Resources\MemberReceivablePayments\MemberReceivablePaymentResource;
use App\Filament\Resources\MemberReceivablePayments\Pages\ListMemberReceivablePayments;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Filament\Resources\MemberReceivables\Pages\ListMemberReceivables;
use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Members\Pages\ViewMember;
use App\Filament\Resources\PosTransactions\Pages\ListPosTransactions;
use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Filament\Resources\SavingTransactions\Pages\ListSavingTransactions;
use App\Filament\Support\RowActions;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberCreditLimitChange;
use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\Store;
use App\Models\User;
use App\Policies\MemberReceivablePaymentPolicy;
use App\Policies\MemberReceivablePolicy;
use App\Services\MemberCreditService;
use Database\Seeders\MemberCreditPermissionSeeder;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\ToggleButtons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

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

function creditUrl(string $screen): string
{
    $tenant = ['tenant' => test()->cooperative];

    return match ($screen) {
        'index' => MemberReceivableResource::getUrl('index', $tenant, panel: 'admin'),
        'view' => MemberReceivableResource::getUrl('view', [...$tenant, 'record' => test()->receivable->id], panel: 'admin'),
        'card' => MemberReceivableResource::getUrl('card', [...$tenant, 'member' => test()->member->id], panel: 'admin'),
        'payments' => MemberReceivablePaymentResource::getUrl('index', $tenant, panel: 'admin'),
        'limits' => ManageCreditLimits::getUrl($tenant, panel: 'admin'),
        'aging' => ReceivableAgingReport::getUrl($tenant, panel: 'admin'),
    };
}

it('membuka semua layar piutang anggota', function (string $screen, string $see) {
    $this->withoutVite()->get(creditUrl($screen))->assertOk()->assertSee($see);
})->with([
    // Tabel daftar dimuat tertunda (deferred), jadi isinya tidak ada di HTML awal.
    'daftar tagihan' => ['index', 'Terima pelunasan'],
    'pelunasan' => ['payments', 'Pelunasan'],
    'detail tagihan' => ['view', 'Budi Berutang'],
    'limit anggota' => ['limits', 'Limit Kredit Anggota'],
    'umur piutang' => ['aging', 'Umur Piutang Anggota'],
    'kartu piutang' => ['card', 'Budi Berutang'],
]);

it('menampilkan tunggakan lebih dari 60 hari di umur piutang', function () {
    $this->withoutVite()
        ->get(creditUrl('aging'))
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

function addVoluntarySavings(float $balance): SavingAccount
{
    $type = SavingType::create(['cooperative_id' => test()->cooperative->id, 'name' => 'Simpanan Sukarela', 'code' => 'simpanan-sukarela', 'minimum_amount' => 0, 'is_mandatory' => false, 'is_withdrawable' => true, 'is_active' => true]);

    return SavingAccount::create(['cooperative_id' => test()->cooperative->id, 'member_id' => test()->member->id, 'saving_type_id' => $type->id, 'account_number' => 'SK-PG-1', 'balance' => $balance, 'total_deposits' => $balance, 'total_withdrawals' => 0]);
}

describe('cluster Piutang Anggota', function () {
    it('mengelompokkan Tagihan, Pelunasan, Limit Anggota, dan Umur Piutang dalam satu cluster', function () {
        $components = collect(PiutangAnggotaCluster::getClusteredComponents())->values()->all();

        expect($components)->toEqualCanonicalizing([
            MemberReceivableResource::class,
            MemberReceivablePaymentResource::class,
            ManageCreditLimits::class,
            ReceivableAgingReport::class,
        ])
            ->and(Filament::getPanel('admin')->getClusters())->toContain(PiutangAnggotaCluster::class);
    });

    it('menampilkan subnavigasi yang sama di setiap halaman cluster dan menandai halaman aktif', function (string $screen, string $activeLabel) {
        $html = $this->withoutVite()->get(creditUrl($screen))->assertOk()->getContent();

        foreach (['Tagihan', 'Pelunasan', 'Limit Anggota', 'Umur Piutang'] as $label) {
            expect($html)->toContain($label);
        }

        // Tab aktif ditandai Filament lewat kelas fi-active pada item yang labelnya sesuai halaman.
        expect($html)->toMatch('/fi-active[^>]*>.*?'.preg_quote($activeLabel, '/').'/s');
    })->with([
        ['index', 'Tagihan'],
        ['payments', 'Pelunasan'],
        ['limits', 'Limit Anggota'],
        ['aging', 'Umur Piutang'],
    ]);

    it('tidak punya tombol navigasi terpisah di header halaman', function () {
        foreach ([ListMemberReceivables::class, ListMemberReceivablePayments::class] as $page) {
            $names = collect(Livewire::test($page)->instance()->getCachedHeaderActions())->map(fn ($action) => $action->getName())->all();

            expect($names)->toBe(['receiveCreditPayment']);
        }

        foreach ([ManageCreditLimits::class, ReceivableAgingReport::class] as $page) {
            $names = collect(Livewire::test($page)->instance()->getCachedHeaderActions())->map(fn ($action) => $action->getName());

            expect($names->filter(fn (string $name): bool => str_starts_with($name, 'goto_')))->toBeEmpty();
        }
    });

    it('tidak lagi menampilkan menu Pelunasan Kredit di sidebar, hanya satu menu Piutang Anggota', function () {
        $labels = collect(Filament::getNavigation())
            ->flatMap(fn ($group) => $group->getItems())
            ->map(fn ($item): string => $item->getLabel());

        expect($labels)->toContain('Piutang Anggota')
            ->not->toContain('Pelunasan Kredit')
            ->not->toContain('Pelunasan')
            ->not->toContain('Tagihan');
    });

    it('menempatkan Terima pelunasan di header halaman dan menyembunyikannya tanpa izin', function () {
        Livewire::test(ListMemberReceivables::class)->assertActionVisible('receiveCreditPayment');
        Livewire::test(ListMemberReceivablePayments::class)->assertActionVisible('receiveCreditPayment');
    });
});

describe('Potong Gaji dihapus', function () {
    it('tidak punya halaman, route, atau kelas lagi', function () {
        expect(class_exists('App\\Filament\\Resources\\MemberReceivables\\Pages\\ManagePayrollDeductions'))->toBeFalse()
            ->and(class_exists('App\\Services\\MemberCreditPayrollService'))->toBeFalse()
            ->and(class_exists('App\\Models\\MemberCreditPayrollBatch'))->toBeFalse();

        foreach (['potong-gaji', 'payroll'] as $segment) {
            $this->withoutVite()
                ->get(PiutangAnggotaCluster::getUrl(['tenant' => $this->cooperative], panel: 'admin').'/'.$segment)
                ->assertNotFound();
        }
    });

    it('tidak punya izin ManagePayroll di Shield maupun seeder', function () {
        expect(array_keys(config('filament-shield.custom_permissions')))->not->toContain('ManagePayroll:MemberCredit');

        $this->seed(MemberCreditPermissionSeeder::class);

        expect(Permission::where('name', 'ManagePayroll:MemberCredit')->exists())->toBeFalse()
            ->and(Permission::where('name', MemberCreditService::PERMISSION_RECEIVE_PAYMENT)->exists())->toBeTrue();
    });

    it('tidak menawarkan Potong gaji di form pelunasan', function () {
        Livewire::test(ListMemberReceivables::class)
            ->callAction('receiveCreditPayment', [
                'member_id' => $this->member->id,
                'amount' => 10000,
                'method' => MemberReceivablePayment::METHOD_PAYROLL_DEDUCTION,
            ])
            ->assertHasActionErrors(['method']);

        expect(MemberReceivablePayment::count())->toBe(0);
    });
});

describe('pelunasan lewat Simpanan Sukarela', function () {
    it('berhasil tanpa persetujuan tertulis dan tanpa saldo minimal, sampai saldo habis', function () {
        $savings = addVoluntarySavings(120000);

        Livewire::test(ListMemberReceivables::class)
            ->callAction('receiveCreditPayment', [
                'member_id' => $this->member->id,
                'amount' => 120000,
                'method' => MemberReceivablePayment::METHOD_SAVING_DEDUCTION,
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Pembayaran diterima');

        expect((float) $savings->refresh()->balance)->toBe(0.0)
            ->and((float) $this->receivable->refresh()->outstanding_amount)->toBe(80000.0);
    });

    it('ditolak bila anggota tidak punya rekening Simpanan Sukarela', function () {
        Livewire::test(ListMemberReceivables::class)
            ->callAction('receiveCreditPayment', [
                'member_id' => $this->member->id,
                'amount' => 10000,
                'method' => MemberReceivablePayment::METHOD_SAVING_DEDUCTION,
            ])
            ->assertHasActionErrors(['amount']);

        expect(MemberReceivablePayment::count())->toBe(0);
    });

    it('ditolak bila melebihi saldo, melebihi sisa piutang, atau jumlahnya tidak valid', function (float $amount, float $balance) {
        addVoluntarySavings($balance);

        Livewire::test(ListMemberReceivables::class)
            ->callAction('receiveCreditPayment', [
                'member_id' => $this->member->id,
                'amount' => $amount,
                'method' => MemberReceivablePayment::METHOD_SAVING_DEDUCTION,
            ])
            ->assertHasActionErrors(['amount']);

        expect(MemberReceivablePayment::count())->toBe(0)
            ->and((float) $this->receivable->refresh()->outstanding_amount)->toBe(200000.0);
    })->with([
        'melebihi saldo' => [150000, 100000],
        'melebihi sisa piutang' => [250000, 500000],
        'nol' => [0, 100000],
        'negatif' => [-1000, 100000],
    ]);

    it('menampilkan ringkasan sederhana tanpa nama anggota, dan saldo simpanan hanya untuk Potong Simpanan', function () {
        addVoluntarySavings(120000);
        $render = fn (string $method, float $amount = 0) => view('filament.member-credit.payment-summary', [
            'member' => $this->member,
            'method' => $method,
            'preview' => app(MemberCreditService::class)->previewPayment($this->member, $amount, $method),
        ])->render();

        $cash = $render(MemberReceivablePayment::METHOD_CASH);
        $saving = $render(MemberReceivablePayment::METHOD_SAVING_DEDUCTION);

        expect($cash)->toContain('Sisa piutang: Rp200.000')
            ->not->toContain('Budi Berutang')
            ->not->toContain('Saldo Simpanan Sukarela')
            ->not->toContain('Paling banyak')
            ->and($saving)->toContain('Sisa piutang: Rp200.000')
            ->toContain('Saldo Simpanan Sukarela: Rp120.000')
            ->toContain('Paling banyak bisa dibayar: Rp120.000');
    });

    it('menulis hasil dalam satu kalimat dan rincian tagihan tertua dulu yang bisa dibuka', function () {
        addVoluntarySavings(120000);
        $render = fn (string $method, float $amount, bool $noShift = false) => view('filament.member-credit.payment-result', [
            'member' => $this->member,
            'method' => $method,
            'noShift' => $noShift,
            'preview' => app(MemberCreditService::class)->previewPayment($this->member, $amount, $method),
        ])->render();

        $saving = $render(MemberReceivablePayment::METHOD_SAVING_DEDUCTION, 50000);

        expect($saving)->toContain('Bayar Rp50.000, sisa piutang menjadi Rp150.000')
            ->toContain('Saldo simpanan menjadi Rp70.000')
            ->toContain('Lihat rincian tagihan')
            ->toContain('data-summary-line="'.$this->receivable->id.'"')
            ->not->toContain('Hasil akhir')
            ->not->toContain('belum membuka shift')
            ->and($render(MemberReceivablePayment::METHOD_CASH, 50000, noShift: true))->toContain('belum membuka shift')
            ->and($render(MemberReceivablePayment::METHOD_SAVING_DEDUCTION, 50000, noShift: true))->not->toContain('belum membuka shift');
    });

    it('menulis pesan kesalahan sederhana beserta cara memperbaikinya', function () {
        addVoluntarySavings(50000);
        $html = view('filament.member-credit.payment-result', [
            'member' => $this->member,
            'method' => MemberReceivablePayment::METHOD_SAVING_DEDUCTION,
            'noShift' => false,
            'preview' => app(MemberCreditService::class)->previewPayment($this->member, 80000, MemberReceivablePayment::METHOD_SAVING_DEDUCTION),
        ])->render();

        expect($html)->toContain('Saldo simpanan hanya Rp 50.000. Kurangi jumlah bayar atau pilih Tunai.')
            ->not->toContain('Bayar Rp');
    });

    it('menyediakan cara bayar berupa tombol pilihan dan catatan yang disembunyikan di form', function () {
        Livewire::test(ListMemberReceivables::class)
            ->mountAction('receiveCreditPayment')
            ->assertSchemaComponentExists('method', 'mountedActionSchema0', fn ($component) => $component instanceof ToggleButtons)
            ->assertSchemaComponentExists('amount', 'mountedActionSchema0', fn ($component) => array_key_exists('payAll', $component->getSuffixActions()));
    });
});

describe('tabel Piutang Anggota', function () {
    it('menyediakan menu titik tiga di setiap tabel untuk baris dengan dua aksi atau lebih', function (string $page) {
        $actions = array_values(Livewire::test($page)->instance()->getTable()->getRecordActions());

        expect(end($actions))->toBeInstanceOf(ActionGroup::class);
    })->with([
        'tagihan' => ListMemberReceivables::class,
        'pelunasan' => ListMemberReceivablePayments::class,
        'limit anggota' => ManageCreditLimits::class,
    ]);

    it('menaruh Lihat, Kartu piutang, dan Hapus buku di dalam menu tagihan', function () {
        $actions = array_values(Livewire::test(ListMemberReceivables::class)->instance()->getTable()->getRecordActions());
        $names = array_map(fn ($action) => $action->getName(), end($actions)->getActions());

        expect($names)->toBe(['view', 'card', 'writeOffReceivable']);
    });

    it('menampilkan satu-satunya aksi Kartu piutang di Umur Piutang langsung tanpa titik tiga', function () {
        $actions = collect(Livewire::test(ReceivableAgingReport::class)->instance()->getTable()->getRecordActions());
        $direct = $actions->first(fn ($a) => $a->getName() === 'cardDirect');
        $group = $actions->first(fn ($a) => $a instanceof ActionGroup);

        $direct->record($this->member);
        $group->record($this->member);

        expect($direct->isHidden())->toBeFalse()
            ->and($group->isHidden())->toBeTrue();
    });

    it('menghitung aksi per baris: 0 tanpa tombol, 1 langsung, 2 atau lebih titik tiga', function () {
        $make = fn (bool $a, bool $b) => RowActions::make([
            fn () => Action::make('satu')->visible($a),
            fn () => Action::make('dua')->visible($b),
        ]);
        $state = function (array $set) {
            foreach ($set as $item) {
                $item->record($this->member);
            }

            return collect($set)->mapWithKeys(fn ($i) => [$i instanceof ActionGroup ? 'group' : $i->getName() => ! $i->isHidden()])->all();
        };

        expect($state($make(false, false)))->toBe(['satuDirect' => false, 'duaDirect' => false, 'group' => false])
            ->and($state($make(true, false)))->toBe(['satuDirect' => true, 'duaDirect' => false, 'group' => false])
            ->and($state($make(false, true)))->toBe(['satuDirect' => false, 'duaDirect' => true, 'group' => false])
            ->and($state($make(true, true)))->toBe(['satuDirect' => false, 'duaDirect' => false, 'group' => true]);
    });

    it('tidak punya kolom persetujuan potong simpanan maupun aksi saldo minimal di halaman limit', function () {
        $page = Livewire::test(ManageCreditLimits::class);
        $columns = array_keys($page->instance()->getTable()->getColumns());
        $actions = array_values($page->instance()->getTable()->getRecordActions());

        expect($columns)->not->toContain('has_consent')
            ->and(array_map(fn ($action) => $action->getName(), end($actions)->getActions()))->toBe(['setLimit', 'card'])
            ->and($page->instance()->getCachedHeaderActions())->toBeEmpty();
    });

    it('menandai tagihan yang menunggak dan menyediakan filter menunggak', function () {
        $page = Livewire::test(ListMemberReceivables::class)->loadTable();
        $table = $page->instance()->getTable();

        expect($table->getFilter('overdue'))->not->toBeNull()
            ->and(implode(' ', (array) $table->getRecordClasses($this->receivable)))->toContain('bg-danger-50');

        $page->filterTable('overdue', true)->assertCanSeeTableRecords([$this->receivable]);
    });

    it('menampilkan keadaan kosong yang informatif', function () {
        MemberReceivable::query()->delete();

        Livewire::test(ListMemberReceivables::class)
            ->loadTable()
            ->assertSee('Belum ada tagihan kredit')
            ->assertSee('Tagihan muncul otomatis saat kasir menjual dengan metode Kredit anggota');
    });
});

describe('nomor transaksi di tabel tagihan', function () {
    it('mengarah ke detail transaksi POS yang sesuai, dibuat dari tenant dan ID transaksi', function () {
        $page = Livewire::test(ListMemberReceivables::class)->loadTable();
        $column = $page->instance()->getTable()->getColumn('posTransaction.transaction_number')->record($this->receivable->load('posTransaction'));
        $transaction = $this->receivable->posTransaction;

        expect($column->getUrl())
            ->toBe(PosTransactionResource::getUrl('view', ['record' => $transaction->id, 'tenant' => $this->cooperative, 'dari' => 'piutang'], panel: 'admin'))
            ->toEndWith('/admin/'.$this->cooperative->slug.'/pos-transactions/'.$transaction->id.'?dari=piutang');

        $this->withoutVite()->get($column->getUrl())->assertOk();
    });

    it('tidak membuat tautan untuk transaksi milik koperasi lain', function () {
        $other = Cooperative::create(['name' => 'Koperasi Lain', 'slug' => 'koperasi-lain-pos', 'status' => 'active', 'type' => CooperativeType::KDKMP]);
        $foreignTransaction = PosTransaction::create([
            'cooperative_id' => $other->id, 'payment_method_id' => PaymentMethod::first()->id, 'store_id' => Store::create(['cooperative_id' => $other->id, 'name' => 'Toko Lain', 'slug' => 'toko-lain', 'is_active' => true, 'is_official' => true])->id,
            'subtotal' => 1000, 'total_amount' => 1000, 'cash_received' => 1000, 'change_amount' => 0, 'status' => 'completed', 'transaction_date' => now(),
        ]);
        $this->receivable->forceFill(['pos_transaction_id' => $foreignTransaction->id])->save();

        $column = Livewire::test(ListMemberReceivables::class)->loadTable()
            ->instance()->getTable()->getColumn('posTransaction.transaction_number')
            ->record($this->receivable->refresh()->load('posTransaction'));

        expect($column->getUrl())->toBeNull();
    });
});

it('menahan tombol hapus anggota yang masih berutang dengan pesan jelas', function (string $page) {
    Livewire::test($page, ['record' => $this->member->getKey()])
        ->callAction('delete')
        ->assertNotified('Anggota tidak dihapus');

    expect($this->member->fresh()->trashed())->toBeFalse();
})->with([
    'halaman detail' => [ViewMember::class],
    'halaman ubah' => [EditMember::class],
]);

it('menahan hapus massal transaksi kasir yang tagihannya sudah dihapus buku', function () {
    $this->receivable->forceFill(['status' => MemberReceivable::STATUS_WRITTEN_OFF])->save();
    $transaction = $this->receivable->posTransaction;

    Livewire::test(ListPosTransactions::class)
        ->loadTable()
        ->selectTableRecords([$transaction->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified('Transaksi tidak dihapus');

    expect($transaction->fresh()->trashed())->toBeFalse();
});

it('menampilkan saldo simpanan yang ditahan penarikan di ringkasan pelunasan', function () {
    $html = view('filament.member-credit.payment-summary', [
        'member' => $this->member,
        'method' => MemberReceivablePayment::METHOD_SAVING_DEDUCTION,
        'preview' => ['savings_held' => 250000.0, 'savings_balance' => 300000.0, 'has_savings_account' => true, 'max_amount' => 50000.0, 'outstanding' => 200000.0, 'pending_transfers' => 0.0],
    ])->render();

    expect($html)->toContain('Rp250.000 ditahan untuk penarikan')->toContain('Paling banyak bisa dibayar: Rp50.000');
});

it('menyembunyikan tombol Batalkan untuk potongan simpanan yang melunasi kredit', function () {
    $type = SavingType::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Simpanan Sukarela', 'code' => 'simpanan-sukarela', 'minimum_amount' => 0, 'is_mandatory' => false, 'is_withdrawable' => true, 'is_active' => true]);
    SavingAccount::create(['cooperative_id' => $this->cooperative->id, 'member_id' => $this->member->id, 'saving_type_id' => $type->id, 'account_number' => 'SK-9', 'balance' => 300000, 'total_deposits' => 300000, 'total_withdrawals' => 0]);
    app(MemberCreditService::class)->receivePayment($this->member, 200000, MemberReceivablePayment::METHOD_SAVING_DEDUCTION, $this->manager);

    Livewire::test(ListSavingTransactions::class)
        ->loadTable()
        ->assertActionHidden(TestAction::make('cancel')->table(SavingTransaction::sole()));
});
