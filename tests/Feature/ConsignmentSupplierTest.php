<?php

declare(strict_types=1);

use App\Filament\Resources\Consignments\Suppliers\Pages\ListSuppliers;
use App\Filament\Resources\Consignments\Suppliers\Pages\ServeConsignor;
use App\Filament\Resources\Consignments\Suppliers\SupplierResource;
use App\Models\ConsignmentSettlement;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentCountService;
use App\Services\Consignment\ConsignmentDocumentBuilder;
use App\Services\Consignment\ConsignmentSettlementService;
use App\Services\Consignment\SupplierService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\ConsignmentWorld;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = ConsignmentWorld::create();
    $this->person = ['type' => 'individual', 'identity_number' => '3603010101900001', 'name' => 'Budi Santoso', 'phone' => '081234567890'];
    $this->save = fn (array $data, ?Supplier $supplier = null, $actor = null): Supplier => app(SupplierService::class)->save(
        $this->world->cooperative->id, $data, $actor ?? $this->world->manager, $supplier,
    );
    $this->open = function ($user): void {
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->world->cooperative->refresh(), isQuiet: true);
    };
});

it('menyimpan email perorangan bila diisi dan menolak yang salah', function () {
    expect(($this->save)([...$this->person, 'email' => 'budi@contoh.test'])->email)->toBe('budi@contoh.test')
        ->and(fn () => ($this->save)([...$this->person, 'email' => 'bukan-email']))->toThrow(RuntimeException::class, 'Email belum benar');
});

it('menyimpan perorangan bukan anggota dan badan usaha dengan email PIC', function () {
    $person = ($this->save)($this->person);
    $business = ($this->save)(['type' => 'business', 'identity_number' => '1234567890123', 'name' => 'CV Rasa Nusantara', 'phone' => '021-5551234', 'email' => 'pic@rasa.test']);

    expect($person->membershipLabel())->toBe('Bukan anggota')
        ->and($person->email)->toBeNull()
        ->and($business->email)->toBe('pic@rasa.test')
        ->and($business->type->label())->toBe('Badan usaha');
});

it('menolak isian supplier yang tidak lengkap atau kembar', function (array $data, string $message) {
    ($this->save)($this->person);

    expect(fn () => ($this->save)([...$this->person, 'identity_number' => '3603010101900002', ...$data]))->toThrow(RuntimeException::class, $message);
})->with([
    'KTP kurang angka' => [['identity_number' => '36030101'], 'No. KTP harus 16 angka'],
    'NIB salah' => [['type' => 'business', 'email' => 'a@b.test'], 'NIB harus 13 angka'],
    'tanpa email PIC' => [['type' => 'business', 'identity_number' => '1234567890123'], 'Email PIC belum diisi'],
    'nomor HP salah' => [['phone' => 'abc'], 'Nomor HP belum benar'],
    'KTP kembar' => [['identity_number' => '3603 0101 0190 0001'], 'sudah terdaftar atas nama Budi Santoso'],
]);

it('menandai anggota dari tautan maupun dari No. KTP yang sama', function () {
    $linked = $this->world->member('Rina');
    $sameIdentity = $this->world->member('Joko');
    $sameIdentity->update(['nik' => '3603010101900009']);

    $rina = ($this->save)([...$this->person, 'member_id' => $linked->id]);
    $joko = ($this->save)([...$this->person, 'identity_number' => '3603010101900009', 'name' => 'Joko']);

    expect($rina->membershipLabel())->toBe('Anggota')
        ->and($joko->member_id)->toBe($sameIdentity->id)
        ->and(Supplier::query()->membership(true)->pluck('id')->all())->toBe([$this->world->siti->id, $rina->id, $joko->id]);

    // Anggota yang keluar tidak lagi bertanda Anggota, tetapi supplier-nya masih bisa diubah.
    $linked->update(['membership_status' => 'resigned']);
    expect($rina->fresh()->membershipLabel())->toBe('Bukan anggota')
        ->and(Supplier::query()->membership(false)->pluck('id')->all())->toBe([$rina->id])
        ->and(($this->save)([...$this->person, 'name' => 'Rina Baru', 'member_id' => $linked->id], $rina->fresh())->name)->toBe('Rina Baru')
        ->and(fn () => ($this->save)([...$this->person, 'identity_number' => '3603010101900010', 'member_id' => $linked->id]))->toThrow(RuntimeException::class, 'tidak aktif');
});

it('tidak menautkan badan usaha ke anggota', function () {
    $rina = $this->world->member('Rina');
    $business = ($this->save)(['type' => 'business', 'identity_number' => '1234567890123', 'name' => 'CV Rina', 'phone' => '021-5551234', 'email' => 'pic@rina.test', 'member_id' => $rina->id]);

    expect($business->member_id)->toBeNull()
        ->and($business->membershipLabel())->toBe('Bukan anggota');
});

it('baru menampilkan pilihan anggota setelah dicentang, dan hanya untuk perorangan', function () {
    ($this->open)($this->world->manager);

    Livewire::test(ListSuppliers::class)
        ->mountAction('createSupplier')
        ->assertFormFieldVisible('is_member')
        ->assertFormFieldHidden('member_id')
        ->set('mountedActions.0.data.is_member', true)
        ->assertFormFieldVisible('member_id')
        ->callMountedAction()
        ->assertHasFormErrors(['member_id' => 'required'])
        ->set('mountedActions.0.data.type', 'business')
        ->assertFormFieldHidden('is_member')
        ->assertFormFieldHidden('member_id');
});

it('mencentang anggota saat mengubah supplier yang sudah tertaut', function () {
    ($this->open)($this->world->manager);

    Livewire::test(ListSuppliers::class)
        ->mountAction(TestAction::make('editSupplier')->table($this->world->siti))
        ->assertSchemaStateSet(['is_member' => true, 'member_id' => $this->world->sitiMember->id]);
});

it('membatasi perubahan supplier pada pengatur barang titipan', function () {
    expect(fn () => ($this->save)($this->person, null, $this->world->clerk))->toThrow(RuntimeException::class, 'tidak memiliki izin');
});

it('menjalankan titipan bukan anggota sampai dibayar tunai, tanpa Simpanan Sukarela', function () {
    $budi = ($this->save)($this->person);
    $product = $this->world->product('Sambal Bawang', supplier: $budi);
    $receipt = $this->world->receive($product, 10);
    $this->world->sell([[$product, 4]]);
    app(ConsignmentCountService::class)->record($budi, 'period_end', [['product_id' => $product->id, 'expected' => 6, 'shelf' => 6]], $this->world->manager);
    $settlements = app(ConsignmentSettlementService::class);

    expect(implode("\n", app(ConsignmentDocumentBuilder::class)->receipt($receipt->fresh())['lines']))->toContain('Budi Santoso')->toContain('Bukan anggota')
        ->and($settlements->preview($budi))->toMatchArray(['amount' => 40000.0, 'store_debt' => 0.0])
        ->and(fn () => $settlements->pay($budi, ConsignmentSettlement::METHOD_SAVING_DEPOSIT, 40000, $this->world->treasurer))->toThrow(RuntimeException::class, 'bukan anggota aktif');
    expect(ConsignmentSettlement::query()->exists())->toBeFalse();

    ($this->open)($this->world->treasurer);
    Livewire::test(ServeConsignor::class, ['record' => $budi->id])
        ->assertSee(['Rp40.000', 'Bukan anggota'])
        ->assertDontSee('Simpanan Sukarela')
        ->call('askPayment')
        ->callMountedAction()
        ->assertActionMounted('printSettlement');

    expect((float) ConsignmentSettlement::query()->sole()->amount)->toBe(40000.0)
        ->and($this->world->consignmentDebt())->toBe(0.0);
});

it('menambah, mengubah, dan menyaring supplier dari layarnya', function () {
    ($this->open)($this->world->manager);

    $page = Livewire::test(ListSuppliers::class)
        ->callAction('createSupplier', $this->person)
        ->assertHasNoActionErrors()
        ->assertNotified('Budi Santoso disimpan');
    $budi = Supplier::query()->where('name', 'Budi Santoso')->sole();
    $page->assertRedirect(SupplierResource::getUrl('serve', ['record' => $budi]));

    $page = Livewire::test(ListSuppliers::class);
    $page->assertTableColumnStateSet('membership', 'Bukan anggota', $budi)
        ->assertTableColumnStateSet('membership', 'Anggota', $this->world->siti)
        ->assertTableColumnExists('membership', fn (TextColumn $column): bool => $column->getColor('Anggota') === 'info', $this->world->siti)
        ->assertTableColumnExists('membership', fn (TextColumn $column): bool => $column->getColor('Bukan anggota') === 'success', $budi)
        ->filterTable('membership', true)
        ->assertCanSeeTableRecords([$this->world->siti])
        ->assertCanNotSeeTableRecords([$budi])
        ->resetTableFilters()
        ->callAction(TestAction::make('editSupplier')->table($budi), ['type' => 'business', 'identity_number' => '1234567890123', 'email' => ''])
        ->assertHasActionErrors(['email' => 'required'])
        ->callMountedAction()
        ->unmountAction()
        ->callAction(TestAction::make('toggleActive')->table($budi));

    expect($budi->refresh()->is_active)->toBeFalse();
});

it('mengisi data supplier dari anggota yang dipilih', function () {
    $rina = $this->world->member('Rina');
    $rina->update(['nik' => '3603010101900077']);
    ($this->open)($this->world->manager);

    Livewire::test(ListSuppliers::class)
        ->mountAction('createSupplier')
        ->set('mountedActions.0.data.is_member', true)
        ->set('mountedActions.0.data.member_id', $rina->id)
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(Supplier::query()->where('member_id', $rina->id)->sole())
        ->name->toBe('Rina')->identity_number->toBe('3603010101900077')->phone->toBe($rina->phone);
});

it('mengganti isian anggota sebelumnya saat pilihan anggotanya diganti, tanpa menimpa ketikan', function () {
    $rina = $this->world->member('Rina');
    $rina->update(['nik' => '3603010101900077']);
    $joko = $this->world->member('Joko');
    $joko->update(['nik' => '3603010101900088']);
    ($this->open)($this->world->manager);

    Livewire::test(ListSuppliers::class)
        ->mountAction('createSupplier')
        ->set('mountedActions.0.data.is_member', true)
        ->set('mountedActions.0.data.member_id', $rina->id)
        ->set('mountedActions.0.data.phone', '081200000000')
        ->set('mountedActions.0.data.member_id', $joko->id)
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(Supplier::query()->where('member_id', $joko->id)->sole())
        ->name->toBe('Joko')->identity_number->toBe('3603010101900088')->phone->toBe('081200000000');
});

it('menolak No. KTP milik anggota lain dan anggota yang sudah menjadi supplier', function () {
    $rina = $this->world->member('Rina');
    $rina->update(['nik' => '3603010101900077']);
    $joko = $this->world->member('Joko');

    expect(fn () => ($this->save)([...$this->person, 'identity_number' => '3603010101900077', 'member_id' => $joko->id]))
        ->toThrow(RuntimeException::class, 'milik anggota Rina, bukan Joko')
        ->and(fn () => ($this->save)([...$this->person, 'member_id' => $this->world->sitiMember->id]))
        ->toThrow(RuntimeException::class, 'sudah terdaftar sebagai supplier Siti Aminah');

    // Supplier yang sudah tertaut tetap bisa diubah.
    expect(($this->save)([...$this->person, 'name' => 'Siti A', 'member_id' => $this->world->sitiMember->id], $this->world->siti)->name)->toBe('Siti A');
});

it('menahan pengunduran diri anggota selama titipan supplier-nya belum selesai', function () {
    $this->world->receive($this->world->product(), 5);

    expect(app(ConsignmentAccess::class)->memberObligation($this->world->sitiMember->id))->toContain('masih ada barang titipannya');
});

it('memindahkan penitip lama menjadi supplier tanpa mengubah catatannya, dan bisa dikembalikan', function () {
    $product = $this->world->product();
    $this->world->receive($product, 10);
    $this->world->sell([[$product, 4]]);
    app(ConsignmentCountService::class)->record($this->world->siti, 'payout', [['product_id' => $product->id, 'expected' => 6, 'shelf' => 5, 'lost' => 1]], $this->world->manager);
    app(ConsignmentSettlementService::class)->pay($this->world->siti, 'cash', 50000, $this->world->treasurer);
    $this->world->sitiMember->forceFill(['nik' => '3603010101900055'])->save();
    $entries = fn (): array => DB::table('consignment_entries')->orderBy('id')->get(['kind', 'quantity', 'amount', 'count_id', 'settlement_id'])->toArray();
    $before = $entries();
    $migration = require database_path('migrations/2026_12_29_100000_create_suppliers_table.php');

    $migration->down();
    expect(Schema::hasTable('suppliers'))->toBeFalse()
        ->and(DB::table('products')->where('id', $product->id)->value('consignor_member_id'))->toBe($this->world->sitiMember->id)
        ->and(DB::table('consignment_entries')->pluck('member_id')->unique()->all())->toBe([$this->world->sitiMember->id]);

    // Server yang izinnya belum pernah dipasang: migrasi memasangnya, jadi menu Ketua langsung muncul.
    Permission::query()->where('name', 'like', '%:Consignment')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $migration->up();
    expect(Role::catalog()->where('name', 'Ketua')->sole()->permissions()->where('name', 'like', '%:Consignment')->pluck('name')->all())
        ->toEqualCanonicalizing(['Receive:Consignment', 'Return:Consignment', 'ManageTerms:Consignment', 'ViewReport:Consignment']);

    $supplier = Supplier::query()->sole();
    expect($supplier->only(['name', 'identity_number', 'member_id']))->toBe(['name' => 'Siti Aminah', 'identity_number' => '3603010101900055', 'member_id' => $this->world->sitiMember->id])
        ->and($product->fresh()->supplier_id)->toBe($supplier->id)
        ->and($entries())->toEqual($before);

    foreach (['consignment_receipts', 'consignment_counts', 'consignment_settlements', 'consignment_entries'] as $table) {
        expect(DB::table($table)->pluck('supplier_id')->unique()->values()->all())->toBe([$supplier->id]);
    }

    // Izin yang dicabut pengurus tidak kembali saat migrasinya dijalankan.
    $migration->down();
    Role::catalog()->where('name', 'Ketua')->sole()->revokePermissionTo('Receive:Consignment');
    $migration->up();
    expect(Role::catalog()->where('name', 'Ketua')->sole()->permissions()->where('name', 'Receive:Consignment')->exists())->toBeFalse();

    // Mengubah tabel menyimpan data uji ini secara permanen, jadi uji berikutnya mulai dari basis data baru.
    RefreshDatabaseState::$migrated = false;
});
