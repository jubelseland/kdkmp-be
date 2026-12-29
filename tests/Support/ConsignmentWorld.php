<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\CooperativeType;
use App\Enums\SupplierType;
use App\Livewire\Pos;
use App\Models\ChartOfAccount;
use App\Models\ConsignmentReceipt;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Consignment\ConsignmentProductService;
use App\Services\Consignment\ConsignmentReceivingService;
use App\Services\ProductFifoStockService;
use App\Support\PermissionTeam;
use Database\Seeders\AdminRolesSeeder;
use Database\Seeders\ConsignmentPermissionSeeder;
use Database\Seeders\PosPagePermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Koperasi contoh untuk tes barang titipan: toko resmi, bagan akun, pengurus dengan peran aslinya, dan Bu Siti
 * sebagai penitip. Harga contoh sama dengan PRD: bagian penitip Rp10.000, harga jual Rp12.000.
 */
final class ConsignmentWorld
{
    private const ACCOUNTS = [
        ['1101', 'Kas', 'asset', 'debit'],
        ['1102', 'Bank', 'asset', 'debit'],
        ['1103', 'Piutang Usaha Gerai', 'asset', 'debit'],
        ['1111', 'Persediaan Gerai', 'asset', 'debit'],
        ['2101', 'Simpanan Sukarela Anggota', 'liability', 'credit'],
        ['2107', 'Utang Konsinyasi', 'liability', 'credit'],
        ['4101', 'Penjualan pada Anggota', 'revenue', 'credit'],
        ['4102', 'Penjualan non Anggota', 'revenue', 'credit'],
        ['4110', 'Pendapatan Konsinyasi', 'revenue', 'credit'],
        ['5101', 'Harga Pokok Penjualan', 'expense', 'debit'],
        ['5401', 'Beban Lainnya', 'expense', 'debit'],
    ];

    public Cooperative $cooperative;

    public Store $store;

    /** Wakil Ketua Bidang Usaha: kasir, penerima titipan, dan pengatur harga. */
    public User $manager;

    /** Sekretaris: menerima dan menghitung titipan, tanpa mengatur harga. */
    public User $clerk;

    public User $treasurer;

    /** Penitip yang juga anggota; data anggotanya di $sitiMember. */
    public Supplier $siti;

    public Member $sitiMember;

    public PaymentMethod $cash;

    public PosShift $shift;

    public static function create(bool $enabled = true): self
    {
        $world = new self;

        foreach (self::ACCOUNTS as [$code, $name, $type, $normal]) {
            ChartOfAccount::create([
                'cooperative_id' => null, 'code' => $code, 'name' => $name, 'account_type' => $type, 'category' => 'Test',
                'normal_balance' => $normal, 'cash_flow_category' => 'operating', 'level' => 1, 'order' => 1, 'is_active' => true,
            ]);
        }

        $world->cooperative = Cooperative::create([
            'name' => 'Koperasi Titipan',
            'slug' => 'koperasi-titipan',
            'status' => 'active',
            'type' => CooperativeType::KDKMP,
        ]);
        $world->cooperative->forceFill(['consignment_enabled' => $enabled])->save();
        $world->store = Store::create([
            'cooperative_id' => $world->cooperative->id,
            'name' => 'Gerai Titipan',
            'slug' => 'gerai-titipan',
            'store_type' => 'grocery',
            'is_official' => true,
            'is_active' => true,
        ]);

        PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
        (new AdminRolesSeeder)->run();
        (new PosPagePermissionSeeder)->run();
        (new ConsignmentPermissionSeeder)->run();

        $world->manager = $world->user('Wakil Ketua Bidang Usaha');
        $world->clerk = $world->user('Sekretaris');
        $world->treasurer = $world->user('Bendahara');
        $world->sitiMember = $world->member('Siti Aminah');
        $world->siti = $world->supplier('Siti Aminah', $world->sitiMember);
        $world->cash = $world->paymentMethod('Tunai', 'cash');
        $world->shift = PosShift::factory()->create([
            'cooperative_id' => $world->cooperative->id,
            'store_id' => $world->store->id,
            'cashier_id' => $world->manager->id,
            'opening_cash' => 0,
        ]);

        return $world;
    }

    public function user(string $roleName): User
    {
        $user = User::factory()->create(['cooperative_id' => $this->cooperative->id, 'status' => 'approved']);
        PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
        PermissionTeam::syncUserRoles($user, [Role::catalog()->where('name', $roleName)->value('id')]);
        PermissionTeam::activate((int) $this->cooperative->id);
        $user->unsetRelation('roles');

        return $user;
    }

    /** Tambahkan izin lain ke peran pengguna, mis. menjual kredit. */
    public function grant(User $user, string ...$permissions): void
    {
        PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
        $role = Role::find(DB::table('model_has_roles')->where('model_id', $user->id)->value('role_id'));

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            $role->givePermissionTo($permission);
        }

        PermissionTeam::activate((int) $this->cooperative->id);
        $user->unsetRelation('roles')->unsetRelation('permissions');
    }

    public function member(string $name): Member
    {
        return Member::create([
            'cooperative_id' => $this->cooperative->id,
            'full_name' => $name,
            'member_number' => 'A-'.fake()->unique()->numerify('######'),
            'membership_status' => 'active',
            'phone' => fake()->unique()->numerify('08##########'),
        ]);
    }

    public function supplier(string $name, ?Member $member = null): Supplier
    {
        return Supplier::create([
            'cooperative_id' => $this->cooperative->id,
            'type' => SupplierType::Individual,
            'identity_number' => fake()->unique()->numerify('36030###########1'),
            'name' => $name,
            'phone' => fake()->unique()->numerify('08##########'),
            'member_id' => $member?->id,
            'is_active' => true,
        ]);
    }

    public function paymentMethod(string $name, string $type): PaymentMethod
    {
        return PaymentMethod::create([
            'cooperative_id' => $this->cooperative->id,
            'name' => $name,
            'type' => $type,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $prices
     */
    public function product(string $name = 'Keripik Singkong', array $data = [], array $prices = [], ?Supplier $supplier = null): Product
    {
        return app(ConsignmentProductService::class)->register(
            $supplier ?? $this->siti,
            ['name' => $name, 'category' => 'packaged_food', 'unit' => 'bungkus', 'food_permit_number' => 'P-IRT 1234', ...$data],
            ['value' => 10000, 'selling_price' => 12000, ...$prices],
            $this->manager,
        );
    }

    public function receive(Product $product, mixed $quantity, ?string $expiresOn = '+30 days'): ConsignmentReceipt
    {
        return app(ConsignmentReceivingService::class)->receive(
            $product->supplier,
            [['product_id' => $product->id, 'quantity' => $quantity, 'expires_on' => $expiresOn === null ? null : now()->modify($expiresOn)->toDateString()]],
            $this->manager,
        );
    }

    /** Barang milik koperasi sendiri, untuk struk campuran. */
    public function ownProduct(string $name = 'Beras 5kg', int $price = 50000, int $cost = 40000, int $stock = 50): Product
    {
        $product = Product::create([
            'cooperative_id' => $this->cooperative->id,
            'store_id' => $this->store->id,
            'name' => $name,
            'unit' => 'pcs',
            'type' => 'grocery',
            'purchase_price' => $cost,
            'selling_price' => $price,
            'stock_quantity' => $stock,
            'is_active' => true,
        ]);
        ProductStockLayer::create([
            'product_id' => $product->id,
            'cooperative_id' => $this->cooperative->id,
            'quantity_remaining' => $stock,
            'unit_cost' => $cost,
            'opened_at' => now(),
        ]);
        $product->ensureDefaultUnit();

        return $product;
    }

    /**
     * Jual lewat layar kasir dan kembalikan komponennya.
     *
     * @param  list<array{0: Product, 1: int, 2?: int}>  $lines  [barang, jumlah, diskon per barang]
     */
    public function checkout(array $lines, string $discount = '', ?PaymentMethod $method = null, ?Member $buyer = null): Testable
    {
        session()->flush();
        test()->actingAs($this->manager);
        $component = Livewire::test(Pos::class);

        if ($buyer) {
            $component->set('member_id', $buyer->id);
        }

        foreach (array_values($lines) as $index => $line) {
            $component->call('addToOrder', $line[0]->id);
            $component->call('syncLineQuantity', $index, $line[1]);

            if (isset($line[2])) {
                $component->call('syncLineDiscount', $index, (string) $line[2]);
            }
        }

        if ($discount !== '') {
            $component->call('syncTransactionDiscount', '', $discount);
        }

        $component->set('payment_method_id', ($method ?? $this->cash)->id);

        if (($method ?? $this->cash)->type === 'cash') {
            $component->set('cash_received', number_format((float) $component->get('grand_total'), 0, '', '.'));
        }

        return $component->call('checkout');
    }

    /** @param  list<array{0: Product, 1: int, 2?: int}>  $lines */
    public function sell(array $lines, string $discount = '', ?PaymentMethod $method = null, ?Member $buyer = null): PosTransaction
    {
        $this->checkout($lines, $discount, $method, $buyer)->assertHasNoErrors()->assertSet('showConfirmationModal', true);

        return PosTransaction::query()->latest('id')->firstOrFail();
    }

    /**
     * Baris jurnal sebagai [kode akun => debit − kredit], dijumlah untuk semua jurnal dokumen itu.
     *
     * @return array<string, float>
     */
    public function journal(Model $source): array
    {
        return $this->balances(JournalEntry::query()
            ->where('reference_type', $source::class)
            ->where('reference_id', $source->getKey())
            ->pluck('id')
            ->all());
    }

    /** Saldo kredit akun 2107 dari semua jurnal, termasuk yang masih draf. */
    public function consignmentDebt(): float
    {
        return -($this->balances(JournalEntry::query()->pluck('id')->all())['2107'] ?? 0.0);
    }

    public function layerTotal(Product $product): int
    {
        return app(ProductFifoStockService::class)->remainingQuantityForProduct($product->id);
    }

    /**
     * @param  list<int>  $journalIds
     * @return array<string, float>
     */
    private function balances(array $journalIds): array
    {
        return JournalEntryDetail::query()
            ->whereIn('journal_entry_id', $journalIds)
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_entry_details.chart_of_account_id')
            ->groupBy('chart_of_accounts.code')
            ->selectRaw('chart_of_accounts.code as code, SUM(debit_amount) - SUM(credit_amount) as net')
            ->pluck('net', 'code')
            ->map(fn ($net): float => round((float) $net, 2))
            ->filter(fn (float $net): bool => abs($net) >= 0.01)
            ->sortKeys()
            ->all();
    }
}
