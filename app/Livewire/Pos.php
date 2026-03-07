<?php

namespace App\Livewire;

use App\Models\Product;
use Livewire\Component;
use Livewire\WithPagination;
use App\Models\PaymentMethod;
use App\Services\DirectPrintService;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use App\Models\ProductCategory;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Store;

class Pos extends Component
{
    use WithPagination;

    public int | string $perPage = 10;
    public $categories;
    public $selectedCategory;
    public $search = '';
    public $print_via_bluetooth = true;
    public $barcode = '';
    public $name = 'Umum';
    public $member_id = null;
    public $members = [];
    public $payment_method_id;
    public $payment_methods;
    public $order_items = [];
    public $total_price = 0;
    public $cash_received = '';
    public $change = 0;
    public $showConfirmationModal = false;
    public $showCheckoutModal = false;
    public $orderToPrint = null;
    public $is_cash = true;
    public $selected_payment_method = null;

    protected $listeners = [
        'scanResult' => 'handleScanResult',
    ];

    public function mount()
    {
        $user = Auth::user();
        if (!$user || !$user->cooperative_id) {
            Notification::make()
                ->title('Akses ditolak')
                ->body('Akun Anda belum terhubung dengan koperasi. Hubungi admin untuk menghubungkan akun Anda.')
                ->danger()
                ->send();
            abort(403, 'Akun belum terhubung dengan koperasi');
        }

        // Default: cetak via bluetooth dimatikan jika tidak ada konfigurasi
        $this->print_via_bluetooth = true;

        // Mengambil data kategori dan menambahkan data 'Semua' sebagai pilihan pertama
        $this->categories = collect([['id' => null, 'name' => 'Semua']])
            ->merge(ProductCategory::select('id', 'name')->get());

        // Jika session 'orderItems' ada, maka ambil data nya dan simpan ke dalam property $order_items
        if (session()->has('orderItems')) {
            $this->order_items = session('orderItems');
            $this->calculateTotal();
        }

        $this->payment_methods = PaymentMethod::query()->where('is_active', true)->get();

        // Muat daftar anggota aktif berdasarkan koperasi user
        $this->members = \App\Models\Member::query()
            ->select('id', 'full_name', 'member_number')
            ->where('cooperative_id', $user->cooperative_id)
            ->where('membership_status', 'active')
            ->orderBy('full_name')
            ->get();
    }

    public function render()
    {
        $user = Auth::user();
        $officialStore = $this->getOfficialStore();

        $products = Product::query()
            ->where('is_active', true)
            ->where('stock_quantity', '>', 0)
            ->when($officialStore, function ($query) use ($officialStore, $user) {
                return $query->where('store_id', $officialStore->id)
                    ->where('cooperative_id', $user->cooperative_id);
            })
            ->when($this->selectedCategory !== null, function ($query) {
                return $query->whereHas('categories', function ($cq) {
                    $cq->where('product_categories.id', $this->selectedCategory);
                });
            })
            ->where(function ($query) {
                return $query->where('name', 'LIKE', '%' . $this->search . '%')
                    ->orWhere('sku', 'LIKE', '%' . $this->search . '%')
                    ->orWhere('barcode', 'LIKE', '%' . $this->search . '%');
            })
            ->orderBy('name')
            ->paginate($this->perPage);

        return view('livewire.pos', [
            'products' => $products,
        ]);
    }

    public function updatedPaymentMethodId($value)
    {
        if ($value) {
            $paymentMethod = PaymentMethod::find($value);
            $this->selected_payment_method = $paymentMethod;
            $this->is_cash = $paymentMethod ? (($paymentMethod->type === 'cash') || (strtoupper($paymentMethod->code ?? '') === 'CASH')) : false;

            if (!$this->is_cash) {
                $this->cash_received = $this->total_price;
                $this->change = 0;
            } else {
                $this->calculateChange();
            }
        }
    }

    public function updatedCashReceived($value)
    {
        if ($this->is_cash) {
            // Remove thousand separator dots before calculation
            $this->cash_received = $value;
            $this->calculateChange();
        }
    }

    public function updatedMemberId($value)
    {
        // Jika memilih anggota, otomatis isi nama customer untuk struk
        if ($value) {
            $member = \App\Models\Member::select('id', 'full_name', 'member_number')->find($value);
            if ($member) {
                $this->name = $member->full_name;
            }
        } else {
            // Jika kembali ke umum, set nama default
            $this->name = 'Umum';
        }
    }

    public function calculateChange()
    {
        // Remove thousand separator dots and convert to number
        $cleanValue = str_replace('.', '', $this->cash_received);
        $cashReceived = floatval($cleanValue);
        $totalPrice = floatval($this->total_price);

        if ($cashReceived >= $totalPrice) {
            $this->change = $cashReceived - $totalPrice;
        } else {
            $this->change = 0;
        }
    }

    // Helper method to get numeric value from formatted input
    public function getCashReceivedNumeric()
    {
        return floatval(str_replace('.', '', $this->cash_received));
    }

    public function updatedBarcode($barcode)
    {
        $user = Auth::user();
        $officialStore = $this->getOfficialStore();

        $product = Product::where('barcode', $barcode)
            ->where('is_active', true)
            ->when($officialStore, function ($query) use ($officialStore, $user) {
                return $query->where('store_id', $officialStore->id)
                    ->where('cooperative_id', $user->cooperative_id);
            })
            ->first();

        if ($product) {
            $this->addToOrder($product->id);
        } else {
            Notification::make()
                ->title('Product not found ' . $barcode)
                ->danger()
                ->send();
        }

        // Reset barcode
        $this->barcode = '';
    }

    public function handleScanResult($decodedText)
    {
        $user = Auth::user();
        $officialStore = $this->getOfficialStore();

        $product = Product::where('barcode', $decodedText)
            ->where('is_active', true)
            ->when($officialStore, function ($query) use ($officialStore, $user) {
                return $query->where('store_id', $officialStore->id)
                    ->where('cooperative_id', $user->cooperative_id);
            })
            ->first();

        if ($product) {
            $this->addToOrder($product->id);
        } else {
            Notification::make()
                ->title('Product not found ' . $decodedText)
                ->danger()
                ->send();
        }

        // Reset barcode
        $this->barcode = '';
    }

    public function setCategory($categoryId = null)
    {
        $this->selectedCategory = $categoryId;
    }

    public function addToOrder($productId)
    {
        $product = Product::find($productId);

        if ($product) {
            // Cari apakah item sudah ada di dalam order
            $existingItemKey = array_search($productId, array_column($this->order_items, 'product_id'));

            // Jika item sudah ada, tambahkan 1 quantity
            if ($existingItemKey !== false) {
                if ($this->order_items[$existingItemKey]['quantity'] >= $product->stock_quantity) {
                    Notification::make()
                        ->title('Stok barang tidak mencukupi')
                        ->danger()
                        ->send();
                    return;
                } else {
                    $this->order_items[$existingItemKey]['quantity']++;
                }
            }
            // Jika item belum ada, tambahkan item baru ke dalam order
            else {
                $image = null;
                $images = $product->images ?? [];
                if (is_array($images) && count($images) > 0) {
                    $image = $images[0];
                }

                $selling = $product->selling_price;
                $purchase = $product->purchase_price ?? 0;

                $this->order_items[] = [
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'price' => $selling,
                    'cost_price' => $purchase,
                    'total_profit' => $selling - $purchase,
                    'image_url' => $image,
                    'quantity' => 1,
                ];
            }

            // Simpan perubahan order ke session
            session()->put('orderItems', $this->order_items);

            // Recalculate total
            $this->calculateTotal();

            // Recalculate change if cash payment
            if ($this->is_cash && !empty($this->cash_received)) {
                $this->calculateChange();
            }
        }
    }

    public function loadOrderItems($orderItems)
    {
        $this->order_items = $orderItems;
        session()->put('orderItems', $orderItems);
    }

    public function updateQuantity($product_id, $index)
    {
        // Ambil nilai quantity dari input
        $inputQty = $this->order_items[$index]['quantity'];

        // Validasi minimal 1
        if ($inputQty < 1) {
            $this->order_items[$index]['quantity'] = 1;

            Notification::make()
                ->title('Quantity minimal 1')
                ->warning()
                ->send();

            return;
        }

        // Cek apakah produk ada
        $product = Product::find($product_id);

        if (!$product) {
            Notification::make()
                ->title('Produk tidak ditemukan')
                ->danger()
                ->send();

            return;
        }

        // Validasi stok
        if ($inputQty > $product->stock_quantity) {
            $this->order_items[$index]['quantity'] = $product->stock_quantity;

            Notification::make()
                ->title('Stok barang tidak mencukupi. Maksimal: ' . $product->stock)
                ->danger()
                ->send();

            return;
        }

        // Simpan session (jika semua validasi lolos)
        session()->put('orderItems', $this->order_items);
    }

    public function increaseQuantity($product_id)
    {
        $product = Product::find($product_id);

        if (!$product) {
            Notification::make()
                ->title('Produk tidak ditemukan')
                ->danger()
                ->send();
            return;
        }

        // Loop setiap item yang ada di cart
        foreach ($this->order_items as $key => $item) {
            // Jika item yang sedang di-loop sama dengan item yang ingin di tambah
            if ($item['product_id'] == $product_id) {
                // Jika quantity item ditambah 1 masih kurang dari atau sama dengan stok produk maka tambah 1 quantity
                if ($item['quantity'] + 1 <= $product->stock_quantity) {
                    $this->order_items[$key]['quantity']++;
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

        session()->put('orderItems', $this->order_items);

        // Recalculate total and change
        $this->calculateTotal();
        if ($this->is_cash && !empty($this->cash_received)) {
            $this->calculateChange();
        }
    }

    public function decreaseQuantity($product_id)
    {
        // Loop setiap item yang ada di cart
        foreach ($this->order_items as $key => $item) {
            // Jika item yang sedang di-loop sama dengan item yang ingin di kurangi
            if ($item['product_id'] == $product_id) {
                // Jika quantity item lebih dari 1 maka kurangi 1 quantity
                if ($this->order_items[$key]['quantity'] > 1) {
                    $this->order_items[$key]['quantity']--;
                }
                // Jika quantity item 1 maka hapus item dari cart
                else {
                    unset($this->order_items[$key]);
                    $this->order_items = array_values($this->order_items);
                }
                break;
            }
        }

        // Simpan perubahan cart ke session
        session()->put('orderItems', $this->order_items);

        // Recalculate total and change
        $this->calculateTotal();
        if ($this->is_cash && !empty($this->cash_received)) {
            $this->calculateChange();
        }
    }

    public function calculateTotal()
    {
        // Inisialisasi total harga
        $total = 0;

        // Loop setiap item yang ada di cart
        foreach ($this->order_items as $item) {
            // Tambahkan harga setiap item ke total
            $total += $item['quantity'] * $item['price'];
        }

        // Simpan total harga di property $total_price
        $this->total_price = $total;

        // Return total harga
        return $total;
    }

    public function resetOrder()
    {
        // Hapus semua session terkait
        session()->forget(['orderItems', 'name', 'payment_method_id']);

        // Reset variabel Livewire
        $this->order_items = [];
        $this->payment_method_id = null;
        $this->total_price = 0;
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

    public function checkout()
    {
        // Convert formatted cash_received to numeric for validation
        $cashReceivedNumeric = $this->getCashReceivedNumeric();

        // Custom validation messages
        $messages = [
            'payment_method_id.required' => 'Metode pembayaran harus dipilih',
            'cash_received.required' => 'Nominal bayar harus diisi',
            'cash_received_numeric.min' => 'Nominal bayar kurang dari total belanja'
        ];

        // Base validation
        $this->validate([
            'name' => 'string|max:255',
            'member_id' => 'nullable|exists:members,id',
            'payment_method_id' => 'required'
        ], $messages);

        // Additional validation for cash payment
        if ($this->is_cash) {
            if (empty($this->cash_received)) {
                $this->addError('cash_received', 'Nominal bayar harus diisi');
                return;
            }

            if ($cashReceivedNumeric < $this->total_price) {
                $this->addError('cash_received', 'Nominal bayar kurang dari total belanja');
                return;
            }
        }

        $payment_method_id_temp = $this->payment_method_id;
        $cash_received_value = $this->is_cash ? $cashReceivedNumeric : $this->total_price;

        if (session('orderItems') === null || count(session('orderItems')) == 0) {
            Notification::make()
                ->title('Keranjang kosong')
                ->danger()
                ->send();

            $this->showCheckoutModal = false;
        } else {
            $user = Auth::user();
            $officialStore = $this->getOfficialStore();

            if (!$officialStore) {
                Notification::make()
                    ->title('Toko official koperasi belum diset')
                    ->body('Silakan set toko resmi (is_official) untuk koperasi Anda sebelum melakukan transaksi POS.')
                    ->danger()
                    ->send();
                $this->showCheckoutModal = false;
                return;
            }

            // Generate nomor transaksi dengan format: TRX202411190001 (urut berdasarkan hari)
            $today = now();
            $transactionCount = PosTransaction::whereDate('created_at', $today->toDateString())->count();
            $transactionNumber = 'TRX' . $today->format('Ymd') . str_pad($transactionCount + 1, 4, '0', STR_PAD_LEFT);

            $order = PosTransaction::create([
                'payment_method_id' => $payment_method_id_temp,
                'transaction_number' => $transactionNumber,
                'member_id' => $this->member_id,
                'customer_name' => $this->name,
                'subtotal' => $this->total_price,
                'total_amount' => $this->total_price,
                'cash_received' => $cash_received_value,
                'change_amount' => $this->change,
                'status' => 'completed',
                'cashier_id' => $user?->id,
                'transaction_date' => now(),
                'store_id' => $officialStore?->id,
                'cooperative_id' => $user?->cooperative_id,
            ]);

            foreach ($this->order_items as $item) {
                $qty = (int)$item['quantity'];
                $unit = (float)$item['price'];
                $cost = (float)($item['cost_price'] ?? 0);

                // Fallback: if cost_price is 0 or null, try to get from product
                if ($cost <= 0) {
                    $product = Product::find($item['product_id']);
                    if ($product && $product->purchase_price) {
                        $cost = (float)$product->purchase_price;
                    }
                }

                PosTransactionDetail::create([
                    'pos_transaction_id' => $order->id,
                    'product_id' => $item['product_id'],
                    'product_name' => $item['name'] ?? null,
                    'sku' => $item['sku'] ?? null,
                    'quantity' => $qty,
                    'unit_price' => $unit,
                    'cost_price' => $cost,
                    'subtotal' => $qty * $unit,
                    'profit' => ($unit - $cost) * $qty,
                ]);
            }

            // Create journal after all details are created
            $order->refresh();
            $order->load('details.product');
            \App\Services\AutoJournalService::createFromPosTransaction($order);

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
        }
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
        if (!$user || !$user->cooperative_id) {
            return null;
        }

        return Store::official()
            ->where('cooperative_id', $user->cooperative_id)
            ->first();
    }
}
