{{-- Layar kasir offline. Logikanya di public/js/pos-offline-screen.js; Livewire tidak dipakai di sini.
     Tampilannya sengaja memakai kelas yang sama dengan kasir online (livewire/pos.blade.php). --}}
<script src="{{ asset('js/pos-offline-math.js') }}?v={{ filemtime(public_path('js/pos-offline-math.js')) }}"></script>
<script src="{{ asset('js/pos-offline-screen.js') }}?v={{ filemtime(public_path('js/pos-offline-screen.js')) }}"></script>

<div wire:ignore x-data="posOfflineScreen({ lowStock: {{ \App\Models\Product::lowStockThreshold() }} })" x-cloak x-show="open"
    x-on:keydown.window.f4.prevent="open && ! done && openCheckout()"
    x-transition.opacity class="app-pos-offline">
    <header class="app-pos-bar">
        <div class="app-pos-bar-title">
            <h1>Kasir Offline</h1>
            <p>Transaksi disimpan di perangkat ini</p>
        </div>

        <span class="app-pos-offline-chip" x-bind:class="online ? 'app-pos-offline-chip-ok' : ''">
            <x-filament::icon icon="heroicon-m-signal-slash" class="h-4 w-4" x-show="! online" />
            <x-filament::icon icon="heroicon-m-signal" class="h-4 w-4" x-show="online" x-cloak />
            <span x-text="online ? 'Koneksi kembali' : 'Tidak ada koneksi'"></span>
        </span>

        <button type="button" class="app-pos-bar-btn" x-show="pending.length > 0 || failed.length > 0"
            x-on:click="showQueue = ! showQueue">
            <span x-text="pending.length + ' menunggu dikirim'"></span>
            <span class="text-danger-300" x-show="failed.length > 0" x-text="'· ' + failed.length + ' gagal'"></span>
        </button>

        <x-filament::button color="warning" icon="heroicon-m-arrow-uturn-left" x-show="online" x-on:click="close()">
            Kembali ke kasir online
        </x-filament::button>
    </header>

    {{-- Antrean: gagal ditampilkan otomatis agar kasir tidak melewatkannya. --}}
    <section x-show="showQueue || failed.length > 0" x-cloak class="app-pos-offline-queue">
        <template x-for="record in failed" :key="record.uuid">
            <div class="flex flex-wrap items-center gap-3 rounded-lg bg-danger-50 px-3 py-2 dark:bg-danger-500/10">
                <div class="min-w-0 flex-1">
                    <p class="font-medium text-danger-700 dark:text-danger-400">
                        <span x-text="record.number"></span> · <span x-text="queueTotal(record)"></span> ditolak server
                    </p>
                    <p class="text-xs text-gray-600 dark:text-gray-300" x-text="record.error"></p>
                </div>
                <x-filament::button size="xs" color="gray" x-on:click="retry(record)">Coba lagi</x-filament::button>
                <x-filament::button size="xs" color="danger" x-on:click="discard(record)">Hapus dari perangkat</x-filament::button>
            </div>
        </template>
        <template x-for="record in pending" :key="record.uuid">
            <div class="flex items-center gap-3 text-gray-600 dark:text-gray-300" x-show="showQueue">
                <span x-text="record.number"></span>
                <span x-text="queueTotal(record)"></span>
                <span class="text-xs text-gray-400">menunggu dikirim</span>
            </div>
        </template>
    </section>

    <div class="app-pos-grid">
        {{-- Produk --}}
        <div class="app-pos-products">
            <div class="app-pos-search-row">
                <div class="app-pos-search">
                    <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass" class="app-pos-search-field">
                        <input type="text" x-ref="search" x-model="search" autocomplete="off"
                            x-on:keydown.enter.prevent="submitSearch()"
                            x-on:keydown.escape.prevent="search = ''"
                            aria-label="Scan barcode atau cari produk"
                            placeholder="Scan barcode atau ketik nama / SKU produk, lalu Enter" class="fi-input">
                    </x-filament::input.wrapper>
                </div>
            </div>

            <x-filament::tabs class="app-pos-categories" label="Kategori produk">
                <x-filament::tabs.item x-bind:class="{ 'fi-active': categoryId === null }" x-on:click="categoryId = null">
                    Semua
                </x-filament::tabs.item>
                <template x-for="category in catalog?.categories ?? []" :key="category.id">
                    <x-filament::tabs.item x-bind:class="{ 'fi-active': categoryId === category.id }"
                        x-on:click="categoryId = category.id">
                        <span x-text="category.name"></span>
                    </x-filament::tabs.item>
                </template>
            </x-filament::tabs>

            <div class="app-pos-scroll">
                <div class="app-pos-cards">
                    <template x-for="product in products" :key="product.id">
                        <div x-on:click="add(product)" class="app-pos-card"
                            x-bind:class="{ 'app-pos-card-low': isLowStock(product) }">
                            <img x-show="product.image" x-bind:src="product.image" x-bind:alt="product.name" loading="lazy"
                                class="app-pos-card-image">
                            <div x-show="! product.image" class="app-pos-card-image app-pos-placeholder">
                                <x-filament::icon icon="heroicon-o-cube" class="h-8 w-8" />
                            </div>
                            <h3 class="app-pos-card-name" x-text="product.name"></h3>
                            <div class="app-pos-card-row">
                                <p class="app-pos-card-price" x-text="money(unitPrice(product)) + (product.is_weighed ? '/kg' : '')"></p>
                                <span class="app-pos-card-stock" x-text="stockLabel(product)"
                                    x-bind:class="stockLeft(product) <= 0 ? 'text-danger-600' : ''"></span>
                            </div>
                            <span x-show="isLowStock(product)" x-cloak class="app-pos-ribbon" aria-label="Stok menipis">
                                <span>Stok Menipis</span>
                            </span>
                            <span x-show="hasMemberPrice(product)" x-cloak class="app-pos-ribbon app-pos-ribbon-left app-pos-ribbon-member"
                                aria-label="Harga anggota">
                                <span>Harga Anggota</span>
                            </span>
                        </div>
                    </template>
                </div>
                <p class="px-3 py-2 text-sm text-danger-600" x-show="error && cart.length === 0" x-cloak x-text="error"></p>
                <p x-show="products.length === 0" class="py-10 text-center text-sm text-gray-500">
                    Produk tidak ditemukan.
                </p>
            </div>
        </div>

        {{-- Keranjang --}}
        <div class="app-pos-cart">
            <div class="app-pos-cart-head">
                <div class="app-pos-cart-title">
                    <h2>
                        Keranjang
                        <span x-show="cart.length > 0" x-text="cart.length + ' barang'"></span>
                    </h2>
                    <button type="button" class="app-pos-link" x-show="cart.length > 0" x-cloak x-on:click="clearCart()">
                        Kosongkan
                    </button>
                </div>
                <div x-show="onlineSale" x-cloak class="app-pos-takeover" role="status">
                    <p>Keranjang kasir online masih berisi <strong x-text="(onlineSale?.items.length ?? 0) + ' barang'"></strong> yang belum dibayar.</p>
                    <div class="flex gap-2">
                        <button type="button" class="app-pos-btn app-pos-btn-primary flex-1" x-on:click="importOnlineSale()">Pindahkan ke sini</button>
                        <button type="button" class="app-pos-btn app-pos-btn-gray" x-on:click="onlineSale = null">Abaikan</button>
                    </div>
                </div>
                {{-- Tipe pembeli: Umum atau Anggota (daftar anggota aktif disimpan di perangkat saat online). --}}
                <div class="app-pos-buyer" x-on:click.outside="memberListOpen = false">
                    <div class="app-pos-segment" role="group" aria-label="Tipe pembeli">
                        <button type="button" x-bind:aria-pressed="! member && ! memberMode" x-on:click="useGeneral()">Umum</button>
                        <button type="button" x-bind:aria-pressed="!! member || memberMode" x-on:click="useMember()">Anggota</button>
                    </div>

                    <div class="app-pos-member" x-show="memberMode || member" x-cloak>
                        <div class="app-pos-buyer-general" x-show="member" x-cloak>
                            <span class="uppercase" x-text="member?.name"></span>
                            <span class="ms-1 font-mono text-xs text-gray-400" x-text="member?.number"></span>
                        </div>
                        <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass" x-show="! member">
                            <input type="text" x-ref="memberSearch" x-model="memberQuery" autocomplete="off"
                                x-on:click="memberListOpen = true" x-on:input="memberListOpen = true"
                                x-on:keydown.escape.prevent="memberListOpen = false"
                                placeholder="Cari & pilih anggota koperasi..." class="fi-input">
                        </x-filament::input.wrapper>
                        <ul class="app-pos-member-list" role="listbox" x-show="memberListOpen && ! member" x-cloak>
                            <template x-for="item in memberResults" :key="item.id">
                                <li>
                                    <button type="button" role="option" x-on:click="pickMember(item)">
                                        <span class="app-pos-member-name" x-text="item.name"></span>
                                        <span class="app-pos-member-contact" x-text="item.number"></span>
                                    </button>
                                </li>
                            </template>
                            <li class="app-pos-member-none" x-show="memberResults.length === 0"
                                x-text="(catalog?.members ?? []).length === 0 ? 'Belum ada anggota tersimpan di perangkat.' : 'Anggota tidak ditemukan.'"></li>
                        </ul>
                    </div>

                    <p class="app-pos-buyer-hint"
                        x-text="member ? 'Memakai harga anggota bila diisi di master produk.' : 'Mode offline: harga reguler, tanpa anggota.'"></p>
                    <p class="app-pos-buyer-hint" x-show="memberMode || member" x-cloak
                        x-text="'Daftar anggota disalin ' + syncedLabel + '. Anggota baru muncul setelah perangkat online.'"></p>
                </div>
            </div>

            <div class="app-pos-cart-empty" x-show="cart.length === 0">
                <x-filament::icon icon="heroicon-o-shopping-cart" class="mb-3 h-10 w-10" />
                <p class="font-medium">Keranjang kosong</p>
                <p class="text-sm">Scan barang atau pilih produk</p>
            </div>

            <div class="app-pos-cart-body" x-show="cart.length > 0" x-cloak>
                <div class="app-pos-lines">
                    <template x-for="line in cart" :key="line.key">
                        <div class="app-pos-line">
                            <div class="app-pos-line-image">
                                <img x-show="line.product.image" x-bind:src="line.product.image" alt="">
                                <x-filament::icon icon="heroicon-o-cube" class="app-pos-line-icon" x-show="! line.product.image" />
                            </div>
                            <div class="min-w-0">
                                <h4 class="app-pos-line-name" x-text="line.product.name"></h4>
                                <p class="app-pos-line-meta">
                                    <span x-text="money(price(line)) + ' / ' + unitLabel(line)"></span>
                                </p>
                                <p class="text-xs text-warning-600" x-show="stockLeft(line.product) < 0">
                                    Stok tercatat kurang, tetap bisa dijual
                                </p>
                            </div>
                            <div class="app-pos-line-total" x-text="money(lineTotal(line))"></div>
                            <div class="app-pos-line-controls">
                                <div class="app-pos-qty" x-show="line.grams === null">
                                    <button type="button" aria-label="Kurangi jumlah" x-on:click="adjustQuantity(line, -1)">−</button>
                                    <input type="number" min="1" inputmode="numeric" aria-label="Jumlah"
                                        x-bind:value="line.quantity"
                                        x-on:change="setQuantity(line, $event.target.value); $event.target.value = line.quantity">
                                    <button type="button" aria-label="Tambah jumlah" class="app-pos-qty-plus"
                                        x-on:click="adjustQuantity(line, 1)">+</button>
                                </div>
                                <button type="button" class="app-pos-link" x-on:click="remove(line)">Hapus</button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="app-pos-summary">
                    {{-- Diskon transaksi: diciutkan secara default, persen dan nominal saling menggantikan. --}}
                    <div class="rounded-xl px-3 py-2 transition"
                        x-bind:class="discountOpen || totals.discountAmount > 0
                            ? 'border border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900/30'
                            : 'border border-dashed border-gray-300 dark:border-gray-600'">
                        <div class="flex items-center justify-between gap-3">
                            <button type="button" class="flex min-w-0 flex-1 items-center justify-between gap-3 text-left"
                                x-on:click="discountOpen = ! discountOpen" x-bind:aria-expanded="discountOpen">
                                <span class="flex min-w-0 items-center gap-2">
                                    <span class="text-sm font-semibold text-gray-800 dark:text-gray-200"
                                        x-text="discountOpen || totals.discountAmount > 0 ? 'Diskon transaksi' : '+ Tambah diskon transaksi'">+ Tambah diskon transaksi</span>
                                    <span x-show="totals.discountAmount > 0" x-cloak
                                        class="shrink-0 rounded-md bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">Aktif</span>
                                </span>
                                <span class="flex shrink-0 text-gray-400 transition-transform duration-200"
                                    x-bind:class="{ 'rotate-180': discountOpen }">
                                    <x-filament::icon icon="heroicon-m-chevron-down" class="h-5 w-5" />
                                </span>
                            </button>
                            <button type="button" class="shrink-0 text-xs font-medium text-primary-600 hover:underline dark:text-primary-400"
                                x-show="discountOpen" x-cloak x-on:click="clearDiscount()">Hapus</button>
                        </div>

                        <div class="mt-3" x-show="discountOpen" x-cloak>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="mb-1 block text-xs text-gray-500 dark:text-gray-400">Persen (%)</label>
                                    <input type="text" inputmode="decimal" x-model="percent" x-on:input="onPercentInput()"
                                        placeholder="0" class="app-pos-input">
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs text-gray-500 dark:text-gray-400">Nominal (Rp)</label>
                                    <input type="text" inputmode="numeric" x-model="amount" x-on:input="onAmountInput()"
                                        placeholder="0" class="app-pos-input">
                                </div>
                            </div>
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Isi salah satu: persen atau nominal.</p>
                        </div>
                    </div>

                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between text-gray-600 dark:text-gray-400">
                            <span>Subtotal</span><span x-text="money(totals.subtotal)"></span>
                        </div>
                        <div class="flex justify-between text-amber-700 dark:text-amber-400" x-show="totals.discountAmount > 0" x-cloak>
                            <span>Diskon <span x-show="totals.discountPercentage !== null" x-text="'(' + totals.discountPercentage + '%)'"></span></span>
                            <span x-text="'− ' + money(totals.discountAmount)"></span>
                        </div>
                        <div class="flex items-center justify-between border-t border-gray-200 pt-2 dark:border-gray-600">
                            <span class="text-lg font-medium text-gray-600 dark:text-gray-400">Total bayar</span>
                            <span class="text-2xl font-bold text-gray-800 dark:text-white" x-text="money(totals.grandTotal)"></span>
                        </div>
                    </div>

                    <p class="text-sm text-danger-600" x-show="error && ! checkoutOpen" x-text="error"></p>

                    <x-filament::button size="xl" icon="heroicon-m-banknotes" class="w-full" x-on:click="openCheckout()"
                        x-bind:disabled="cart.length === 0">
                        Bayar (F4)
                    </x-filament::button>
                </div>
            </div>
        </div>
    </div>

    {{-- Timbang: berat diketik kasir, satu penimbangan menjadi satu baris. --}}
    <div x-show="weighing" x-cloak class="app-pos-overlay" x-on:keydown.escape.window="weighing = null">
        <div class="app-pos-dialog max-w-sm">
            <form class="space-y-4 p-6" x-on:submit.prevent="addWeighed()">
                <h2 class="app-pos-dialog-title" x-text="'Timbang ' + (weighing?.product.name ?? '')"></h2>
                <label class="block">
                    <span class="app-pos-label" x-text="'Berat (kg), ' + (weighing ? money(unitPrice(weighing.product)) : '') + ' per kg'"></span>
                    <input type="text" inputmode="decimal" autocomplete="off" x-ref="weightInput" x-model="weight"
                        placeholder="Contoh: 1,25" class="app-pos-input">
                </label>
                <p class="text-sm text-danger-600" x-show="weightError" x-text="weightError"></p>
                <div class="flex gap-3">
                    <button type="button" class="app-pos-btn app-pos-btn-gray flex-1" x-on:click="weighing = null">Batal</button>
                    <button type="submit" class="app-pos-btn app-pos-btn-primary flex-1">Masukkan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Pembayaran: modal yang sama dengan kasir online (tunai saja). Enter membayar, Esc membatalkan. --}}
    <div x-show="checkoutOpen" x-cloak class="app-pos-overlay" x-on:keydown.escape.window="closeCheckout()">
        <div class="app-pos-dialog max-w-2xl">
            <div class="app-pos-dialog-inner">
                <form x-on:submit.prevent="pay()" class="app-pos-dialog-form">
                    <div class="app-pos-dialog-head">
                        <h2 class="app-pos-dialog-title">Pembayaran</h2>
                    </div>

                    <div class="app-pos-dialog-body">
                    <div class="app-pos-buyer-line">
                        <x-filament::icon icon="heroicon-o-user-circle" class="h-5 w-5 shrink-0 text-gray-400" />
                        <p class="min-w-0 flex-1 truncate text-sm">
                            <span class="text-gray-500 dark:text-gray-400">Pembeli:</span>
                            <template x-if="member">
                                <span>
                                    <strong x-text="member.name"></strong>
                                    <span class="text-gray-500 dark:text-gray-400" x-text="'· ' + member.number + ' · harga anggota'"></span>
                                </span>
                            </template>
                            <template x-if="! member">
                                <span><strong>Umum</strong> <span class="text-gray-500 dark:text-gray-400">(non-anggota)</span></span>
                            </template>
                        </p>
                        <button type="button" class="app-pos-link shrink-0" x-on:click="closeCheckout()">Ubah</button>
                    </div>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div class="col-span-1 space-y-4">
                            <div class="app-pos-stat app-pos-stat-primary">
                                <template x-if="totals.discountAmount > 0">
                                    <div class="space-y-1">
                                        <div class="flex justify-between text-xs opacity-90">
                                            <span>Subtotal</span><span x-text="money(totals.subtotal)"></span>
                                        </div>
                                        <div class="flex justify-between text-xs opacity-90">
                                            <span>Diskon</span><span x-text="'− ' + money(totals.discountAmount)"></span>
                                        </div>
                                    </div>
                                </template>
                                <div class="app-pos-stat-label">Total bayar</div>
                                <div class="app-pos-stat-value" x-text="money(totals.grandTotal)"></div>
                            </div>

                            <div>
                                <label class="app-pos-label">Metode Pembayaran</label>
                                {{-- Sedikit metode tampil sebagai tombol pilihan, banyak sebagai daftar (sama seperti online). --}}
                                <div class="app-pos-methods" role="radiogroup" aria-label="Metode pembayaran" x-show="methods.length <= 4">
                                    <template x-for="item in methods" :key="item.id">
                                        <button type="button" role="radio" class="app-pos-method"
                                            x-bind:aria-checked="item.id === method?.id" x-on:click="methodId = item.id">
                                            <span x-text="item.name"></span>
                                        </button>
                                    </template>
                                </div>
                                <select class="app-pos-input" x-show="methods.length > 4" x-cloak x-model.number="methodId">
                                    <template x-for="item in methods" :key="item.id">
                                        <option x-bind:value="item.id" x-text="item.name"></option>
                                    </template>
                                </select>
                                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                    Mode offline menerima tunai dan metode manual. Metode otomatis tidak tersedia.
                                </p>
                            </div>
                        </div>

                        <div class="col-span-1 space-y-4">
                            <div class="app-pos-box flex items-center gap-3" x-show="! isCash" x-cloak>
                                <x-filament::icon icon="heroicon-o-information-circle" class="h-6 w-6 shrink-0" />
                                <span class="text-sm">Pembayaran non-tunai diproses sesuai nominal total belanja. Pastikan pembayaran sudah diterima.</span>
                            </div>

                            {{-- QRIS ditampilkan agar pembeli bisa memindai langsung dari layar kasir. --}}
                            <div class="app-pos-qris" x-show="! isCash && (method?.qr_data || method?.qr_url)" x-cloak>
                                <img x-bind:src="method?.qr_data || method?.qr_url" x-bind:alt="'QRIS ' + (method?.name ?? '')">
                                <p class="app-pos-qris-name" x-show="method?.merchant_name" x-text="method?.merchant_name"></p>
                                <p class="app-pos-qris-hint" x-text="'Pindai untuk membayar ' + money(totals.grandTotal)"></p>
                            </div>

                            <div x-show="isCash" x-on:keydown.window="posQuickCashKeys($event, $el)">
                                <label class="app-pos-label">Nominal Bayar</label>
                                <div class="relative">
                                    <span class="absolute left-4 top-1/2 -translate-y-1/2 transform font-medium text-gray-500 dark:text-gray-400">Rp</span>
                                    <input type="text" inputmode="numeric" autocomplete="off" x-ref="cashInput" x-model="cash"
                                        x-on:input="formatInput('cash')" placeholder="0"
                                        class="app-pos-input app-pos-input-money">
                                </div>
                                <div class="mt-3 grid grid-cols-3 gap-2">
                                    <template x-for="value in quickCash" :key="value">
                                        <button type="button" class="app-pos-quick"
                                            x-bind:class="value === totals.grandTotal ? 'app-pos-quick-exact col-span-3' : ''"
                                            x-on:click="cash = value.toLocaleString('id-ID')"
                                            x-text="value === totals.grandTotal ? 'Uang pas (' + money(value) + ')' : value.toLocaleString('id-ID')"></button>
                                    </template>
                                </div>
                            </div>

                            <div class="app-pos-stat" x-show="isCash"
                                x-bind:class="{ 'app-pos-stat-ok': hasInput && shortfall === 0, 'app-pos-stat-warn': shortfall > 0 }">
                                <div class="app-pos-stat-label" x-text="shortfall > 0 ? 'Uang kurang' : 'Kembalian'">Kembalian</div>
                                <div class="app-pos-stat-value" x-text="money(! hasInput ? 0 : (shortfall > 0 ? shortfall : change))">Rp 0</div>
                            </div>
                        </div>
                    </div>

                    <p class="mt-3 text-sm text-danger-600" x-show="error" x-text="error"></p>
                    </div>

                    <div class="app-pos-dialog-foot">
                    <div class="flex gap-3">
                        <button type="button" class="app-pos-btn app-pos-btn-gray flex-1" x-on:click="closeCheckout()">Batal</button>
                        <button type="submit" class="app-pos-btn app-pos-btn-primary app-pos-btn-pay flex-[2]"
                            x-bind:disabled="! canPay">
                            <span x-text="'Bayar ' + money(totals.grandTotal)">Bayar</span>
                        </button>
                    </div>
                    <p class="mt-2 text-center text-xs text-gray-400"><span x-show="isCash">Panah bawah untuk pilih nominal · </span>Enter untuk membayar · Esc untuk batal</p>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Transaksi tersimpan --}}
    <div x-show="done" x-cloak class="app-pos-overlay">
        <div class="app-pos-dialog max-w-sm">
            <div class="space-y-4 p-6 text-center">
                <div class="app-pos-success-icon">
                    <x-filament::icon icon="heroicon-o-check-circle" class="h-8 w-8" />
                </div>
                <div>
                    <p class="text-lg font-semibold">Transaksi tersimpan</p>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        <span x-text="done?.number"></span> · akan dikirim saat koneksi kembali
                    </p>
                </div>
                <div class="text-sm">
                    <p>Total <span class="font-semibold" x-text="money(done?.total_amount ?? 0)"></span></p>
                    <p>Kembalian <span class="font-semibold" x-text="money(done?.change_amount ?? 0)"></span></p>
                </div>
                <div class="flex flex-col gap-2">
                    <button type="button" class="app-pos-btn app-pos-btn-gray" x-on:click="printReceipt()">
                        <x-filament::icon icon="heroicon-m-printer" class="h-5 w-5" />
                        Cetak struk
                    </button>
                    <button type="button" class="app-pos-btn app-pos-btn-primary" x-on:click="newSale()">Transaksi baru</button>
                </div>
            </div>
        </div>
    </div>
</div>
