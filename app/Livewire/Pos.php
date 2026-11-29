<?php

namespace App\Livewire;

use App\Filament\Pages\Pos as PosPage;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\Store;
use App\Models\User;
use App\Services\AutoJournalService;
use App\Services\DirectPrintService;
use App\Services\ProductFifoStockService;
use App\Support\MediaUrl;
use App\Support\SafePermission;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class Pos extends Component
{
    use WithPagination;

    public int|string $perPage = 10;

    public $categories;

    public $selectedCategory;

    public $search = '';

    /** Tautan ke daftar produk untuk keadaan kosong; diisi saat halaman dibuka. */
    public ?string $productsUrl = null;

    public $print_via_bluetooth = true;

    public $name = 'Umum';

    public $member_id = null;

    public $members = [];

    public $payment_method_id;

    public $payment_methods;

    public $order_items = [];

    /** Subtotal keranjang (sebelum diskon). */
    public $total_price = 0;

    /** Input diskon: persen (0–100) dan/atau nominal Rp (format ribuan pakai titik). */
    public string $discount_percent_input = '';

    public string $discount_amount_input = '';

    /** Total setelah diskon — dipakai untuk bayar, validasi, dan jurnal. */
    public float $grand_total = 0;

    public float $applied_discount_amount = 0;

    public ?float $applied_discount_percentage = null;

    public $cash_received = '';

    public $change = 0;

    public $showConfirmationModal = false;

    public $showCheckoutModal = false;

    public $orderToPrint = null;

    public $is_cash = true;

    public $selected_payment_method = null;

    public ?int $pendingUnitProductId = null;

    public function updatedOrderItems(): void
    {
        $this->refreshTotalsFromCart();
    }

    public function mount()
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->cooperative_id) {
            Notification::make()
                ->title('Akses ditolak')
                ->body('Akun Anda belum terhubung dengan koperasi. Hubungi admin untuk menghubungkan akun Anda.')
                ->danger()
                ->send();
            abort(403, 'Akun belum terhubung dengan koperasi');
        }

        $this->assertCanOperatePos($user);

        // Default: cetak via bluetooth dimatikan jika tidak ada konfigurasi
        $this->print_via_bluetooth = true;

        $this->productsUrl = $this->resolveProductsUrl();

        // Mengambil data kategori dan menambahkan data 'Semua' sebagai pilihan pertama
        $this->categories = collect([['id' => null, 'name' => 'Semua']])
            ->merge(ProductCategory::select('id', 'name')->get());

        // Jika session 'orderItems' ada, maka ambil data nya dan simpan ke dalam property $order_items
        if (session()->has('orderItems')) {
            $this->order_items = $this->normalizeOrderItemsFromSession(session('orderItems'));
        }

        if (session()->has('pos_discount_percent_input')) {
            $this->discount_percent_input = (string) session('pos_discount_percent_input', '');
        }
        if (session()->has('pos_discount_amount_input')) {
            $this->discount_amount_input = (string) session('pos_discount_amount_input', '');
        }

        if (session()->has('pos_member_id')) {
            $mid = (int) session('pos_member_id');
            $member = Member::query()
                ->select('id', 'full_name', 'member_number')
                ->where('id', $mid)
                ->where('cooperative_id', $user->cooperative_id)
                ->where('membership_status', 'active')
                ->first();
            if ($member) {
                $this->member_id = $member->id;
                $this->name = $member->full_name;
            } else {
                session()->forget('pos_member_id');
            }
        }

        $this->syncCartPricesToMemberContext();
        $this->calculateTotal();

        $this->payment_methods = PaymentMethod::query()->where('is_active', true)->get();

        // Muat daftar anggota aktif berdasarkan koperasi user
        $this->members = Member::query()
            ->select('id', 'full_name', 'member_number', 'phone')
            ->where('cooperative_id', $user->cooperative_id)
            ->where('membership_status', 'active')
            ->orderBy('full_name')
            ->get();
    }

    public function render()
    {
        $products = $this->sellableProductsQuery()
            ->with([
                'units' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->with('tiers'),
            ])
            ->orderBy('name')
            ->paginate($this->perPage);

        return view('livewire.pos', [
            'products' => $products,
        ]);
    }

    public function updatedPaymentMethodId($value): void
    {
        $this->syncPaymentMethodState($value);
    }

    public function openCheckoutModal(): void
    {
        $this->calculateTotal();
        $this->showCheckoutModal = true;
        $this->syncPaymentMethodState();
    }

    public function closeCheckoutModal(): void
    {
        $this->showCheckoutModal = false;
    }

    /**
     * Sinkron seluruh qty & diskon keranjang dari Alpine dalam satu request, lalu buka modal checkout.
     *
     * @param  array<int, array{index: int, qty: int, discountInput?: string}>  $lines
     */
    public function prepareAndOpenCheckoutModal(array $lines, string $discountPercentInput, string $discountAmountInput): void
    {
        foreach ($lines as $line) {
            $index = (int) ($line['index'] ?? -1);
            if (! isset($this->order_items[$index])) {
                continue;
            }

            $qty = max(1, (int) ($line['qty'] ?? 1));
            $this->applyLineQuantityAtIndex($index, $qty, notifyStockCap: true);

            $this->order_items[$index]['discount_per_item'] = round(
                $this->parseIdRupiahInput((string) ($line['discountInput'] ?? '')),
                2
            );
        }

        $this->discount_percent_input = $discountPercentInput;
        $this->discount_amount_input = $discountAmountInput;
        $this->recalculateCartTotals();

        $this->showCheckoutModal = true;
        $this->syncPaymentMethodState();
    }

    public function syncPaymentMethodState($paymentMethodId = null): void
    {
        $value = $paymentMethodId ?? $this->payment_method_id;
        if (! $value) {
            return;
        }

        $paymentMethod = PaymentMethod::find($value);
        $this->selected_payment_method = $paymentMethod;
        $this->is_cash = $paymentMethod
            ? (($paymentMethod->type === 'cash') || (strtoupper($paymentMethod->code ?? '') === 'CASH'))
            : false;

        if (! $this->is_cash) {
            $this->cash_received = $this->grand_total > 0
                ? number_format($this->grand_total, 0, '', '.')
                : '';
            $this->change = 0;
        } else {
            $this->calculateChange();
        }
    }

    public function updatedCashReceived($value): void
    {
        if ($this->is_cash) {
            $this->syncCashReceived((string) $value);
        }
    }

    /**
     * Sinkron nominal bayar dari input checkout (format ribuan) ke state server.
     */
    public function syncCashReceived(string $formattedValue): void
    {
        if (! $this->is_cash) {
            return;
        }

        $this->cash_received = $formattedValue;
        $this->calculateChange();

        // Hindari re-render modal agar state Alpine (nominal & kembalian) tidak ter-reset.
        $this->skipRender();
    }

    public function updatedMemberId($value): void
    {
        if ($value) {
            session()->put('pos_member_id', (int) $value);
            $member = Member::select('id', 'full_name', 'member_number')->find($value);
            if ($member) {
                $this->name = $member->full_name;
            }
        } else {
            session()->forget('pos_member_id');
            $this->name = 'Umum';
        }

        $this->syncCartPricesToMemberContext();
        $this->calculateTotal();
        if ($this->is_cash && $this->cash_received !== '' && $this->cash_received !== null) {
            $this->calculateChange();
        }
        if (! $this->is_cash && $this->payment_method_id) {
            $this->cash_received = $this->grand_total > 0
                ? number_format($this->grand_total, 0, '', '.')
                : '';
            $this->change = 0;
        }
    }

    /**
     * Harga per unit yang ditampilkan di grid produk POS (sesuai anggota terpilih).
     */
    public function posDisplayUnitPrice(Product $product): float
    {
        $memberId = $this->member_id ? (int) $this->member_id : null;

        $defaultUnit = $this->resolveProductUnit($product);

        if ($defaultUnit) {
            return $defaultUnit->effectivePrice(qty: 1, memberId: $memberId);
        }

        return $product->effectiveSellingPriceForMember($memberId);
    }

    /**
     * Samakan harga baris keranjang dengan master produk & konteks anggota.
     */
    protected function syncCartPricesToMemberContext(): void
    {
        $memberId = $this->member_id ? (int) $this->member_id : null;

        foreach ($this->order_items as $i => $item) {
            $product = Product::find($item['product_id'] ?? null);
            if (! $product) {
                continue;
            }

            $productUnit = null;
            if (! empty($item['product_unit_id'])) {
                $productUnit = ProductUnit::query()
                    ->whereKey((int) $item['product_unit_id'])
                    ->where('product_id', $product->id)
                    ->where('is_active', true)
                    ->with('tiers')
                    ->first();
            }

            $effective = $productUnit
                ? $productUnit->effectivePrice((int) ($item['quantity'] ?? 1), $memberId)
                : $product->effectiveSellingPriceForMember($memberId);
            $cost = (float) ($product->purchase_price ?? 0);

            $this->order_items[$i]['price'] = $effective;
            $this->order_items[$i]['cost_price'] = $cost;
            $this->order_items[$i]['total_profit'] = $effective - $cost;
            $this->order_items[$i]['conversion_factor'] = (int) ($item['conversion_factor'] ?? $productUnit?->conversion_factor ?? 1);
            $this->order_items[$i]['unit_label'] = $item['unit_label'] ?? $productUnit?->label ?? $product->unit;
            $this->order_items[$i] = $this->normalizeSingleOrderItem($this->order_items[$i]);
        }

        session()->put('orderItems', $this->order_items);
    }

    public function calculateChange()
    {
        $cleanValue = str_replace('.', '', (string) $this->cash_received);
        $cashReceived = floatval($cleanValue);
        $due = (float) $this->grand_total;

        $this->change = $cashReceived - $due;
    }

    /**
     * Pastikan setiap baris keranjang punya diskon per unit & nilai valid (0 … harga jual).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeOrderItemsFromSession(array $items): array
    {
        foreach ($items as $i => $item) {
            $items[$i] = $this->normalizeSingleOrderItem($item);
        }

        return array_values($items);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function normalizeSingleOrderItem(array $item): array
    {
        if (! isset($item['discount_per_item'])) {
            $item['discount_per_item'] = 0;
        }

        $unit = (float) ($item['price'] ?? 0);
        $disc = (float) $item['discount_per_item'];
        if ($disc < 0) {
            $disc = 0;
        }
        if ($disc > $unit) {
            $disc = $unit;
        }
        $item['discount_per_item'] = round($disc, 2);

        if (! empty($item['image_url'])) {
            $item['image_display_url'] = MediaUrl::fromKey($item['image_url']);
        } elseif (empty($item['image_display_url'])) {
            $item['image_display_url'] = asset('assets/icons/ic-cube.png');
        }

        return $item;
    }

    /** Harga jual efektif per unit setelah diskon baris. */
    public function lineNetUnit(array $item): float
    {
        $item = $this->normalizeSingleOrderItem($item);
        $unit = (float) $item['price'];

        return max(0.0, $unit - (float) $item['discount_per_item']);
    }

    /** Subtotal baris (qty × harga net per unit). */
    public function lineSubtotal(array $item): float
    {
        return (int) ($item['quantity'] ?? 0) * $this->lineNetUnit($item);
    }

    public function updatedDiscountPercentInput(): void
    {
        // Input diskon transaksi disinkron via syncTransactionDiscount() dari Alpine.
    }

    public function updatedDiscountAmountInput(): void
    {
        // Input diskon transaksi disinkron via syncTransactionDiscount() dari Alpine.
    }

    /**
     * Sinkron qty baris keranjang dari Alpine (tanpa re-render penuh).
     */
    public function syncLineQuantity(int $index, int $quantity): void
    {
        if (! isset($this->order_items[$index])) {
            return;
        }

        if ($quantity < 1) {
            unset($this->order_items[$index]);
            $this->order_items = array_values($this->order_items);
            $this->recalculateCartTotals();
            if ($this->is_cash && $this->cash_received !== '' && $this->cash_received !== null) {
                $this->calculateChange();
            }

            return;
        }

        $this->applyLineQuantityAtIndex($index, $quantity, notifyStockCap: true);

        $this->recalculateCartTotals();
        if ($this->is_cash && $this->cash_received !== '' && $this->cash_received !== null) {
            $this->calculateChange();
        }

        $this->skipRender();
    }

    protected function applyLineQuantityAtIndex(int $index, int $quantity, bool $notifyStockCap = false): void
    {
        if (! isset($this->order_items[$index])) {
            return;
        }

        $product = Product::find((int) $this->order_items[$index]['product_id']);

        if (! $product) {
            if ($notifyStockCap) {
                Notification::make()
                    ->title('Produk tidak ditemukan')
                    ->danger()
                    ->send();
            }

            return;
        }

        $conversionFactor = max(1, (int) ($this->order_items[$index]['conversion_factor'] ?? 1));
        $maxQtyByUnit = (int) floor($product->stock_quantity / $conversionFactor);

        if ($quantity > $maxQtyByUnit) {
            $quantity = max(1, $maxQtyByUnit);

            if ($notifyStockCap) {
                Notification::make()
                    ->title('Stok barang tidak mencukupi. Maksimal: '.$maxQtyByUnit)
                    ->danger()
                    ->send();
            }
        }

        $this->order_items[$index]['quantity'] = $quantity;

        if (! empty($this->order_items[$index]['product_unit_id'])) {
            $productUnit = ProductUnit::query()->with('tiers')->find((int) $this->order_items[$index]['product_unit_id']);
            if ($productUnit) {
                $memberId = $this->member_id ? (int) $this->member_id : null;
                $this->order_items[$index]['price'] = $productUnit->effectivePrice($quantity, $memberId);
            }
        }
    }

    /**
     * Sinkron diskon per baris dari input checkout (format ribuan).
     */
    public function syncLineDiscount(int $index, string $formattedDiscountPerItem): void
    {
        if (! isset($this->order_items[$index])) {
            return;
        }

        $this->order_items[$index]['discount_per_item'] = round(
            $this->parseIdRupiahInput($formattedDiscountPerItem),
            2
        );
        $this->recalculateCartTotals();
        $this->skipRender();
    }

    /**
     * Sinkron diskon transaksi (persen / nominal) dari Alpine.
     */
    public function syncTransactionDiscount(string $percentInput, string $amountInput): void
    {
        $this->discount_percent_input = $percentInput;
        $this->discount_amount_input = $amountInput;
        $this->recalculateCartTotals();
        $this->skipRender();
    }

    /** Hapus diskon transaksi (input + angka terpasang). */
    public function clearDiscount(): void
    {
        $this->discount_percent_input = '';
        $this->discount_amount_input = '';
        $this->recalculateCartTotals();
        $this->skipRender();
    }

    protected function parseIdRupiahInput(string $value): float
    {
        $clean = preg_replace('/[^\d]/', '', $value);

        return $clean === '' ? 0.0 : (float) $clean;
    }

    /**
     * Menghitung diskon efektif: nominal input (jika > 0) mengalahkan persen.
     * Menyimpan ke session agar konsisten dengan keranjang.
     */
    protected function resolveDiscountFromInputs(): void
    {
        $subtotal = (float) $this->total_price;
        $amountFromInput = $this->parseIdRupiahInput($this->discount_amount_input);
        $percentRaw = str_replace(',', '.', trim($this->discount_percent_input));
        $percent = is_numeric($percentRaw) ? (float) $percentRaw : 0.0;

        if ($amountFromInput > 0) {
            $this->applied_discount_amount = min($amountFromInput, $subtotal);
            $this->applied_discount_percentage = $subtotal > 0
                ? round(($this->applied_discount_amount / $subtotal) * 100, 2)
                : null;
        } elseif ($percent > 0) {
            $this->applied_discount_percentage = min($percent, 100.0);
            $this->applied_discount_amount = min(
                round($subtotal * $this->applied_discount_percentage / 100, 0),
                $subtotal
            );
        } else {
            $this->applied_discount_amount = 0.0;
            $this->applied_discount_percentage = null;
        }

        $this->grand_total = max(0.0, $subtotal - $this->applied_discount_amount);

        session()->put('pos_discount_percent_input', $this->discount_percent_input);
        session()->put('pos_discount_amount_input', $this->discount_amount_input);

        if (! $this->is_cash && $this->payment_method_id) {
            $this->cash_received = $this->grand_total > 0
                ? number_format($this->grand_total, 0, '', '.')
                : '';
            $this->change = 0;
        } elseif ($this->is_cash && $this->cash_received !== '' && $this->cash_received !== null) {
            $this->calculateChange();
        }
    }

    // Helper method to get numeric value from formatted input
    public function getCashReceivedNumeric()
    {
        return floatval(str_replace('.', '', $this->cash_received));
    }

    /**
     * Enter pada kolom scan/cari (pemindai barcode juga mengirim Enter). Barcode atau SKU yang
     * persis langsung ditambahkan; selain itu dipakai sebagai pencarian, dan ditambahkan bila
     * hasilnya tepat satu produk.
     *
     * @return bool Apakah ada barang yang ditambahkan ke keranjang.
     */
    public function submitSearch(string $term): bool
    {
        $term = trim($term);

        if ($term === '') {
            return false;
        }

        $product = $this->findProductByCode($term);

        if (! $product) {
            $this->search = $term;
            $this->resetPage();

            $matches = $this->sellableProductsQuery()->limit(2)->get();

            if ($matches->count() === 0) {
                $this->notifyProductNotFound($term);

                return false;
            }

            if ($matches->count() > 1) {
                return false;
            }

            $product = $matches->first();
        }

        $this->addToOrder($product->id);
        $this->search = '';
        $this->resetPage();

        return true;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Produk aktif di toko koperasi dengan barcode, atau SKU, yang persis sama.
     */
    protected function findProductByCode(string $code): ?Product
    {
        $query = $this->scopeToOfficialStore(Product::query()->where('is_active', true));

        return (clone $query)->where('barcode', $code)->first()
            ?? $query->where('sku', $code)->first();
    }

    /**
     * Produk yang bisa dijual sesuai kata pencarian dan kategori terpilih.
     */
    protected function sellableProductsQuery(): Builder
    {
        return $this->scopeToOfficialStore(Product::query())
            ->where('is_active', true)
            ->where('stock_quantity', '>', 0)
            ->when($this->selectedCategory !== null, function ($query) {
                return $query->whereHas('categories', function ($cq) {
                    $cq->where('product_categories.id', $this->selectedCategory);
                });
            })
            ->where(function ($query) {
                return $query->where('name', 'LIKE', '%'.$this->search.'%')
                    ->orWhere('sku', 'LIKE', '%'.$this->search.'%')
                    ->orWhere('barcode', 'LIKE', '%'.$this->search.'%');
            });
    }

    protected function scopeToOfficialStore(Builder $query): Builder
    {
        $user = Auth::user();
        $officialStore = $this->getOfficialStore();

        return $query->when($officialStore, function ($query) use ($officialStore, $user) {
            return $query->where('store_id', $officialStore->id)
                ->where('cooperative_id', $user->cooperative_id);
        });
    }

    protected function notifyProductNotFound(string $term): void
    {
        Notification::make()
            ->title('Produk tidak ditemukan: '.$term)
            ->danger()
            ->send();
    }

    public function resetProductFilters(): void
    {
        $this->search = '';
        $this->selectedCategory = null;
        $this->resetPage();
    }

    protected function resolveProductsUrl(): ?string
    {
        $panel = Filament::getCurrentPanel();
        $tenant = Filament::getTenant();

        if (! $panel || ! $tenant || ! in_array(ProductResource::class, $panel->getResources(), true)) {
            return null;
        }

        return ProductResource::canViewAny()
            ? ProductResource::getUrl('index', panel: $panel->getId(), tenant: $tenant)
            : null;
    }

    public function setCategory($categoryId = null)
    {
        $this->selectedCategory = $categoryId;
    }

    public function addToOrder($productId, ?int $productUnitId = null)
    {
        $product = Product::query()
            ->with(['units' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->with('tiers')])
            ->find($productId);

        if ($product) {
            $memberId = $this->member_id ? (int) $this->member_id : null;
            $productUnit = $this->resolveProductUnit($product, $productUnitId);
            if (! $productUnit) {
                Notification::make()
                    ->title('Satuan produk tidak tersedia')
                    ->danger()
                    ->send();

                return;
            }

            $conversionFactor = max(1, (int) $productUnit->conversion_factor);

            // Cari apakah item sudah ada di dalam order
            $existingItemKey = collect($this->order_items)->search(
                fn (array $item): bool => (int) ($item['product_id'] ?? 0) === (int) $productId
                    && (int) ($item['product_unit_id'] ?? 0) === (int) $productUnit->id
            );

            // Jika item sudah ada, tambahkan 1 quantity
            if ($existingItemKey !== false) {
                $nextQuantity = (int) $this->order_items[$existingItemKey]['quantity'] + 1;
                $requestedBaseQty = $nextQuantity * $conversionFactor;
                if ($requestedBaseQty > $product->stock_quantity) {
                    Notification::make()
                        ->title('Stok barang tidak mencukupi')
                        ->danger()
                        ->send();

                    return;
                }

                $this->order_items[$existingItemKey]['quantity'] = $nextQuantity;
                $effective = $productUnit->effectivePrice($nextQuantity, $memberId);
                $purchase = (float) ($product->purchase_price ?? 0);
                $this->order_items[$existingItemKey]['price'] = $effective;
                $this->order_items[$existingItemKey]['cost_price'] = $purchase;
                $this->order_items[$existingItemKey]['total_profit'] = $effective - $purchase;
                $this->order_items[$existingItemKey]['unit_label'] = $productUnit->label;
                $this->order_items[$existingItemKey]['conversion_factor'] = $conversionFactor;
                $this->order_items[$existingItemKey] = $this->normalizeSingleOrderItem(
                    $this->order_items[$existingItemKey]
                );
            }
            // Jika item belum ada, tambahkan item baru ke dalam order
            else {
                $image = null;
                $images = $product->images ?? [];
                if (is_array($images) && count($images) > 0) {
                    $image = $images[0];
                }

                $selling = $productUnit->effectivePrice(1, $memberId);
                $purchase = (float) ($product->purchase_price ?? 0);

                $this->order_items[] = [
                    'product_id' => $product->id,
                    'product_unit_id' => $productUnit->id,
                    'unit_label' => $productUnit->label,
                    'conversion_factor' => $conversionFactor,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'price' => $selling,
                    'cost_price' => $purchase,
                    'total_profit' => $selling - $purchase,
                    'image_url' => $image,
                    'quantity' => 1,
                    'discount_per_item' => 0,
                ];
            }

            // Recalculate total (termasuk simpan session)
            $this->calculateTotal();

            // Recalculate change if cash payment
            if ($this->is_cash && ! empty($this->cash_received)) {
                $this->calculateChange();
            }

            // Notifikasi jika stok produk hampir habis setelah penambahan ini
            $baseQtyInCart = (int) collect($this->order_items)
                ->where('product_id', $product->id)
                ->sum(fn ($item) => ((int) ($item['quantity'] ?? 0)) * max(1, (int) ($item['conversion_factor'] ?? 1)));
            $remainingStock = $product->stock_quantity - $baseQtyInCart;
            $threshold = Product::lowStockThreshold();

            if ($remainingStock > 0 && $remainingStock <= $threshold) {
                Notification::make()
                    ->title('Stok hampir habis')
                    ->body("{$product->name}: sisa {$remainingStock} unit di gudang.")
                    ->warning()
                    ->send();
            }
        }
    }

    public function loadOrderItems($orderItems)
    {
        $this->order_items = $this->normalizeOrderItemsFromSession($orderItems);
        session()->put('orderItems', $this->order_items);
        $this->syncCartPricesToMemberContext();
        $this->calculateTotal();
    }

    public function updateQuantity($product_id, $index)
    {
        $inputQty = (int) ($this->order_items[$index]['quantity'] ?? 1);
        $this->syncLineQuantity($index, max(1, $inputQty));
    }

    public function increaseQuantity($product_id, ?int $index = null)
    {
        $product = Product::find($product_id);

        if (! $product) {
            Notification::make()
                ->title('Produk tidak ditemukan')
                ->danger()
                ->send();

            return;
        }

        // Loop setiap item yang ada di cart
        foreach ($this->order_items as $key => $item) {
            if ($index !== null && $key !== $index) {
                continue;
            }

            // Jika item yang sedang di-loop sama dengan item yang ingin di tambah
            if ($item['product_id'] == $product_id) {
                $conversionFactor = max(1, (int) ($item['conversion_factor'] ?? 1));
                $nextQuantity = (int) $item['quantity'] + 1;
                $requestedBaseQty = $nextQuantity * $conversionFactor;
                // Jika quantity item ditambah 1 masih kurang dari atau sama dengan stok produk maka tambah 1 quantity
                if ($product->stock_quantity >= $requestedBaseQty) {
                    $this->order_items[$key]['quantity'] = $nextQuantity;

                    if (! empty($item['product_unit_id'])) {
                        $productUnit = ProductUnit::query()->with('tiers')->find((int) $item['product_unit_id']);
                        if ($productUnit) {
                            $memberId = $this->member_id ? (int) $this->member_id : null;
                            $this->order_items[$key]['price'] = $productUnit->effectivePrice($nextQuantity, $memberId);
                        }
                    }
                }
                // Jika quantity item yang ingin di tambah lebih besar dari stok produk maka tampilkan notifikasi
                else {
                    Notification::make()
                        ->title('Stok barang tidak mencukupi')
                        ->danger()
                        ->send();
                }
                // Berhenti loop karena item yang ingin di tambah sudah di temukan
                break;
            }
        }

        $this->calculateTotal();
        if ($this->is_cash && ! empty($this->cash_received)) {
            $this->calculateChange();
        }
    }

    public function decreaseQuantity($product_id, ?int $index = null)
    {
        // Loop setiap item yang ada di cart
        foreach ($this->order_items as $key => $item) {
            if ($index !== null && $key !== $index) {
                continue;
            }

            // Jika item yang sedang di-loop sama dengan item yang ingin di kurangi
            if ($item['product_id'] == $product_id) {
                // Jika quantity item lebih dari 1 maka kurangi 1 quantity
                if ($this->order_items[$key]['quantity'] > 1) {
                    $nextQuantity = (int) $this->order_items[$key]['quantity'] - 1;
                    $this->order_items[$key]['quantity'] = $nextQuantity;

                    if (! empty($item['product_unit_id'])) {
                        $productUnit = ProductUnit::query()->with('tiers')->find((int) $item['product_unit_id']);
                        if ($productUnit) {
                            $memberId = $this->member_id ? (int) $this->member_id : null;
                            $this->order_items[$key]['price'] = $productUnit->effectivePrice($nextQuantity, $memberId);
                        }
                    }
                }
                // Jika quantity item 1 maka hapus item dari cart
                else {
                    unset($this->order_items[$key]);
                    $this->order_items = array_values($this->order_items);
                }
                break;
            }
        }

        $this->calculateTotal();
        if ($this->is_cash && ! empty($this->cash_received)) {
            $this->calculateChange();
        }
    }

    public function calculateTotal()
    {
        $this->recalculateCartTotals();

        return $this->total_price;
    }

    protected function recalculateCartTotals(): void
    {
        foreach ($this->order_items as $i => $item) {
            $this->order_items[$i] = $this->normalizeSingleOrderItem($item);
        }

        $total = 0.0;
        foreach ($this->order_items as $item) {
            $total += $this->lineSubtotal($item);
        }

        $this->total_price = $total;
        session()->put('orderItems', $this->order_items);

        $this->resolveDiscountFromInputs();
    }

    /** Panggil setelah edit diskon per baris (debounce di view). */
    public function refreshTotalsFromCart(): void
    {
        $this->calculateTotal();
        if ($this->is_cash && $this->cash_received !== '' && $this->cash_received !== null) {
            $this->calculateChange();
        }
    }

    public function resetOrder()
    {
        session()->forget([
            'orderItems',
            'name',
            'payment_method_id',
            'pos_discount_percent_input',
            'pos_discount_amount_input',
            'pos_member_id',
        ]);

        $this->order_items = [];
        $this->payment_method_id = null;
        $this->total_price = 0;
        $this->discount_percent_input = '';
        $this->discount_amount_input = '';
        $this->grand_total = 0;
        $this->applied_discount_amount = 0;
        $this->applied_discount_percentage = null;
        $this->cash_received = '';
        $this->change = 0;
        $this->is_cash = true;
        $this->selected_payment_method = null;
        $this->member_id = null;
        $this->name = 'Umum';
    }

    public function formatNumber($value)
    {
        return number_format($value, 0, ',', '.');
    }

    public function checkout(?string $formattedCashReceived = null)
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $this->assertCanOperatePos($user);

        if ($this->is_cash && $formattedCashReceived !== null) {
            $this->cash_received = $formattedCashReceived;
            $this->calculateChange();
        }

        $this->calculateTotal();

        $cashReceivedNumeric = $this->getCashReceivedNumeric();

        if ($this->is_cash && $this->grand_total <= 0) {
            $this->cash_received = '0';
            $this->change = 0;
            $cashReceivedNumeric = 0;
        }

        // Custom validation messages
        $messages = [
            'payment_method_id.required' => 'Metode pembayaran harus dipilih',
            'cash_received.required' => 'Nominal bayar harus diisi',
            'cash_received_numeric.min' => 'Nominal bayar kurang dari total belanja',
        ];

        // Base validation
        $this->validate([
            'name' => 'string|max:255',
            'member_id' => 'nullable|exists:members,id',
            'payment_method_id' => 'required',
        ], $messages);

        if ($this->is_cash && $this->grand_total > 0) {
            if (trim((string) $this->cash_received) === '') {
                $this->addError('cash_received', 'Nominal bayar harus diisi');

                return;
            }

            if ($cashReceivedNumeric < $this->grand_total) {
                $this->addError('cash_received', 'Nominal bayar kurang dari total belanja');

                return;
            }
        }

        $payment_method_id_temp = $this->payment_method_id;
        $cash_received_value = $this->is_cash ? $cashReceivedNumeric : $this->grand_total;

        if (session('orderItems') === null || count(session('orderItems')) == 0) {
            Notification::make()
                ->title('Keranjang kosong')
                ->danger()
                ->send();

            $this->showCheckoutModal = false;
        } else {
            $user = Auth::user();
            $officialStore = $this->getOfficialStore();

            if (! $officialStore) {
                Notification::make()
                    ->title('Toko official koperasi belum diset')
                    ->body('Silakan set toko resmi (is_official) untuk koperasi Anda sebelum melakukan transaksi POS.')
                    ->danger()
                    ->send();
                $this->showCheckoutModal = false;

                return;
            }

            $cooperativeId = (int) $user->cooperative_id;

            try {
                // Seluruh operasi checkout dalam satu DB transaction untuk atomicity.
                // Nomor transaksi di-generate dengan advisory lock agar tidak race condition.
                $order = DB::transaction(function () use (
                    $payment_method_id_temp,
                    $cash_received_value,
                    $cooperativeId,
                    $user,
                    $officialStore,
                ) {
                    $transactionNumber = PosTransaction::generateTransactionNumber($cooperativeId);

                    $txn = PosTransaction::create([
                        'payment_method_id' => $payment_method_id_temp,
                        'transaction_number' => $transactionNumber,
                        'member_id' => $this->member_id,
                        'customer_name' => $this->name,
                        'subtotal' => round($this->total_price, 2),
                        'discount_percentage' => $this->applied_discount_percentage,
                        'discount_amount' => round($this->applied_discount_amount, 2),
                        'tax_amount' => 0,
                        'total_amount' => round($this->grand_total, 2),
                        'cash_received' => $cash_received_value,
                        'change_amount' => max(0, round($this->change, 2)),
                        'status' => 'completed',
                        'cashier_id' => $user?->id,
                        'transaction_date' => now(),
                        'store_id' => $officialStore?->id,
                        'cooperative_id' => $cooperativeId,
                    ]);

                    $fifo = app(ProductFifoStockService::class);

                    foreach ($this->order_items as $item) {
                        $item = $this->normalizeSingleOrderItem($item);
                        $qty = (int) $item['quantity'];
                        $conversionFactor = max(1, (int) ($item['conversion_factor'] ?? 1));
                        $baseQty = $qty * $conversionFactor;
                        $unit = (float) $item['price'];
                        $discPerItem = (float) ($item['discount_per_item'] ?? 0);
                        $netUnit = max(0.0, $unit - $discPerItem);

                        $product = Product::query()->whereKey($item['product_id'])->lockForUpdate()->firstOrFail();
                        $fifoAlloc = $fifo->consumeFifoLayers($product, $baseQty);
                        $baseUnitCost = (float) $fifoAlloc['weighted_unit_cost'];
                        $transactionUnitCost = $baseUnitCost * $conversionFactor;

                        PosTransactionDetail::create([
                            'pos_transaction_id' => $txn->id,
                            'product_id' => $item['product_id'],
                            'product_name' => $item['name'] ?? null,
                            'sku' => $item['sku'] ?? null,
                            'product_unit_id' => $item['product_unit_id'] ?? null,
                            'unit_label' => $item['unit_label'] ?? null,
                            'conversion_factor' => $conversionFactor,
                            'quantity' => $qty,
                            'unit_price' => $unit,
                            'cost_price' => $transactionUnitCost,
                            'discount_per_item' => round($discPerItem, 2),
                            'subtotal' => round($qty * $netUnit, 2),
                            'profit' => round(($netUnit - $transactionUnitCost) * $qty, 2),
                        ]);
                    }

                    return $txn;
                });

                // Jurnal dibuat di luar DB transaction agar tidak memperpanjang lock
                $order->refresh();
                $order->load('details.product');
                AutoJournalService::createFromPosTransaction($order);

                // Simpan ID order untuk cetak
                $this->orderToPrint = $order->id;

                // Tampilkan modal konfirmasi
                $this->showConfirmationModal = true;
                $this->showCheckoutModal = false;

                Notification::make()
                    ->title('Order berhasil disimpan')
                    ->success()
                    ->send();

                $this->resetOrder();
            } catch (\RuntimeException $e) {
                $this->handleCheckoutException($e);
            } catch (\Throwable $e) {
                $this->handleCheckoutException($e);
            }
        }
    }

    /**
     * Tangani exception checkout yang perlu ditampilkan ke kasir.
     */
    protected function handleCheckoutException(\Throwable $e): void
    {
        Notification::make()
            ->title('Checkout gagal')
            ->body($e->getMessage())
            ->danger()
            ->send();
    }

    public function printLocalKabel()
    {
        $directPrint = app(DirectPrintService::class);

        $directPrint->print($this->orderToPrint);

        $this->showConfirmationModal = false;
        $this->orderToPrint = null;
    }

    public function printBluetooth()
    {
        $order = PosTransaction::with(['paymentMethod', 'details.product', 'store'])->findOrFail($this->orderToPrint);
        $items = $order->details;

        $this->dispatch(
            'doPrintReceipt',
            name_kasir: Auth::user()->name,
            store: $order->store,
            order: $order,
            items: $items,
            date: $order->created_at->format('d-m-Y H:i:s')
        );

        $this->showConfirmationModal = false;
        $this->orderToPrint = null;
    }

    protected function getOfficialStore(): ?Store
    {
        $user = Auth::user();
        if (! $user || ! $user->cooperative_id) {
            return null;
        }

        return Store::official()
            ->where('cooperative_id', $user->cooperative_id)
            ->first();
    }

    protected function resolveProductUnit(Product $product, ?int $productUnitId = null): ?ProductUnit
    {
        $units = $product->relationLoaded('units')
            ? $product->units
            : $product->units()->where('is_active', true)->orderBy('sort_order')->get();

        $activeUnits = $units->where('is_active', true)->values();

        if ($activeUnits->isEmpty()) {
            $default = $product->ensureDefaultUnit();
            if ($product->relationLoaded('units')) {
                $product->setRelation('units', $product->units()->where('is_active', true)->orderBy('sort_order')->get());
            }

            return $default->loadMissing('tiers');
        }

        if ($productUnitId) {
            $requested = $activeUnits->firstWhere('id', $productUnitId);
            if ($requested) {
                return $requested->loadMissing('tiers');
            }
        }

        $default = $activeUnits->firstWhere('is_default', true) ?? $activeUnits->first();

        return $default?->loadMissing('tiers');
    }

    private function assertCanOperatePos(User $user): void
    {
        if ($user->isOps() || ! SafePermission::userCanAny($user, [PosPage::SHIELD_PERMISSION])) {
            abort(403, 'Anda tidak memiliki izin untuk memakai Display Kasir.');
        }
    }
}
