<div class="app-pos">
    <div class="app-pos-grid">
        {{-- Produk --}}
        <div class="app-pos-products">
            {{-- Satu kolom untuk cari nama/SKU dan scan barcode. Enter (juga dikirim pemindai) menambah barang. --}}
            <div class="app-pos-search-row">
                <div class="app-pos-search"
                    x-data="{
                        term: @js($search),
                        timer: null,
                        filter() {
                            clearTimeout(this.timer);
                            this.timer = setTimeout(() => this.$wire.set('search', this.term), 300);
                        },
                        async submit() {
                            clearTimeout(this.timer);
                            const value = this.term.trim();
                            if (value === '') {
                                return;
                            }
                            // Dikosongkan lebih dulu agar pindaian berikutnya masuk ke kolom kosong.
                            this.term = '';
                            const added = await this.$wire.submitSearch(value);
                            if (! added && this.term === '') {
                                this.term = value;
                                this.$nextTick(() => this.$refs.input.select());
                            }
                        },
                        clear() {
                            this.term = '';
                            this.filter();
                            this.$refs.input.focus();
                        },
                    }"
                    x-on:pos-search-reset.window="clearTimeout(timer); term = ''; $refs.input.focus()"
                    x-on:keydown.window.f2.prevent="if (! $wire.showCheckoutModal && ! $wire.showConfirmationModal) { $refs.input.focus(); $refs.input.select(); }">
                    <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass" class="app-pos-search-field">
                        <input type="text" id="pos-search" x-ref="input" x-model="term" autofocus autocomplete="off"
                            x-on:input="filter()"
                            x-on:keydown.enter.prevent="submit()"
                            x-on:keydown.escape.prevent="clear()"
                            aria-label="Scan barcode atau cari produk"
                            placeholder="Scan barcode atau ketik nama / SKU produk, lalu Enter (F2)"
                            class="fi-input">
                    </x-filament::input.wrapper>
                </div>
            </div>

            <x-filament::tabs class="app-pos-categories" label="Kategori produk">
                @foreach ($categories as $item)
                <x-filament::tabs.item :active="$selectedCategory === $item['id']"
                    wire:click="setCategory({{ $item['id'] ?? 'null' }})">
                    {{ $item['name'] }}
                </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>

            <div class="app-pos-scroll">
                @php $lowStockThreshold = \App\Models\Product::lowStockThreshold(); @endphp
                @if ($products->isNotEmpty())
                <div class="app-pos-cards">
                    @foreach ($products as $item)
                    @php
                        $isLowStock = $item->stock_quantity > 0 && $item->stock_quantity <= $lowStockThreshold;
                        $img = is_array($item->images) ? ($item->images[0] ?? null) : null;
                    @endphp
                    <div wire:key="pos-product-{{ $item->id }}" wire:click="addToOrder({{ $item->id }})"
                        @class(['app-pos-card', 'app-pos-card-low' => $isLowStock])>
                        @if ($img)
                        <img src="{{ \App\Support\MediaUrl::fromKey($img) }}" alt="{{ $item->name }}" loading="lazy"
                            class="app-pos-card-image">
                        @else
                        <div class="app-pos-card-image app-pos-placeholder">
                            <x-filament::icon icon="heroicon-o-cube" class="h-8 w-8" />
                        </div>
                        @endif
                        <h3 class="app-pos-card-name">{{ $item->name }}</h3>
                        <div class="app-pos-card-row">
                            <p class="app-pos-card-price">
                                Rp {{ number_format($this->posDisplayUnitPrice($item), 0, ',', '.') }}
                            </p>
                            <span class="app-pos-card-stock" title="Stok">stok {{ $item->stock_quantity }}</span>
                        </div>
                        @if ($isLowStock)
                        <x-filament::badge color="warning" class="w-fit">Hampir habis</x-filament::badge>
                        @endif
                        @if ($member_id && $item->member_selling_price !== null)
                        <x-filament::badge color="success" class="w-fit">Harga anggota</x-filament::badge>
                        @endif
                        @if ($item->relationLoaded('units') && $item->units->count() > 0)
                        <div class="app-pos-units">
                            @foreach ($item->units as $unit)
                            <button type="button" wire:click.stop="addToOrder({{ $item->id }}, {{ $unit->id }})"
                                class="app-pos-unit">
                                {{ $unit->label }}
                            </button>
                            @endforeach
                        </div>
                        @endif
                    </div>
                    @endforeach
                </div>
                @else
                @if (filled($search) || $selectedCategory !== null)
                <x-filament::empty-state wire:key="pos-empty-filtered" class="app-pos-empty-full" icon="heroicon-o-magnifying-glass" icon-color="gray"
                    heading="Produk tidak ditemukan"
                    description="Periksa ejaan nama, SKU, atau barcode, atau pilih kategori lain.">
                    <x-slot name="footer">
                        <x-filament::button color="gray" icon="heroicon-m-arrow-path" x-data
                            x-on:click="$dispatch('pos-search-reset')" wire:click="resetProductFilters">
                            Tampilkan semua produk
                        </x-filament::button>
                    </x-slot>
                </x-filament::empty-state>
                @else
                <x-filament::empty-state wire:key="pos-empty-catalog" class="app-pos-empty-full" icon="heroicon-o-cube"
                    heading="Belum ada produk untuk dijual"
                    description="Produk muncul di sini setelah berstatus aktif dan stoknya lebih dari 0.">
                    @if ($productsUrl)
                    <x-slot name="footer">
                        <x-filament::button tag="a" :href="$productsUrl" icon="heroicon-m-cube">
                            Kelola produk
                        </x-filament::button>
                    </x-slot>
                    @endif
                </x-filament::empty-state>
                @endif
                @endif
            </div>

            @if ($products->total() > 0)
            <div class="app-pos-pagination">
                <x-filament::pagination :paginator="$products" :page-options="[5, 10, 20, 50, 100]"
                    current-page-option-property="perPage" />
            </div>
            @endif
        </div>

        {{-- Keranjang --}}
        <div class="app-pos-cart">
            <div class="app-pos-cart-head">
                <div class="app-pos-cart-title">
                    <h2>
                        Keranjang
                        @if (count($order_items) > 0)
                        <span>{{ count($order_items) }} barang</span>
                        @endif
                    </h2>
                    @if (count($order_items) > 0)
                    {{-- Dua kali klik: tanpa dialog browser, dan batal sendiri setelah 3 detik. --}}
                    <span wire:key="pos-clear-cart" x-data="{
                            confirming: false,
                            timer: null,
                            clear() {
                                clearTimeout(this.timer);
                                if (! this.confirming) {
                                    this.confirming = true;
                                    this.timer = setTimeout(() => (this.confirming = false), 3000);
                                    return;
                                }
                                this.confirming = false;
                                this.$wire.resetOrder();
                            },
                        }">
                        <x-filament::link tag="button" color="danger" icon="heroicon-m-trash" x-on:click="clear()">
                            <span x-text="confirming ? 'Klik lagi untuk mengosongkan' : 'Kosongkan'">Kosongkan</span>
                        </x-filament::link>
                    </span>
                    @endif
                </div>

                <div class="app-pos-buyer"
                    x-data="{
                        memberId: @entangle('member_id').live,
                        mode: 'general',
                        open: false,
                        q: '',
                        results: [],
                        picked: null,
                        loading: false,
                        timer: null,
                        request: 0,
                        init() {
                            this.mode = this.memberId ? 'member' : 'general';
                            this.$watch('memberId', (value) => (this.mode = value ? 'member' : 'general'));
                        },
                        useGeneral() {
                            this.mode = 'general';
                            this.close();
                            this.memberId = null;
                        },
                        useMember() {
                            this.mode = 'member';
                        },
                        openList() {
                            if (! this.open) {
                                this.q = '';
                                this.results = [];
                                this.open = true;
                                this.search();
                            }
                        },
                        type(value) {
                            this.open = true;
                            this.q = value;
                            this.loading = true;
                            clearTimeout(this.timer);
                            this.timer = setTimeout(() => this.search(), 300);
                        },
                        async search() {
                            clearTimeout(this.timer);
                            // Hanya jawaban pencarian terakhir yang dipakai.
                            const request = ++this.request;
                            this.loading = true;
                            const results = await this.$wire.searchMembers(this.q);
                            if (request === this.request) {
                                this.results = results;
                                this.loading = false;
                            }
                        },
                        async submit() {
                            if (! this.open) {
                                this.openList();
                                return;
                            }
                            // Enter sebelum hasil tiba tidak boleh memilih hasil pencarian lama.
                            if (this.loading) {
                                await this.search();
                            }
                            this.pick(this.results[0]);
                        },
                        selectedName() {
                            const id = Number(this.memberId);
                            const member = [this.picked, this.$wire.selectedMember].find((m) => m && m.id === id);
                            return member ? member.name : '';
                        },
                        pick(member) {
                            if (! member) {
                                return;
                            }
                            this.picked = member;
                            this.memberId = member.id;
                            this.close();
                            document.getElementById('pos-search')?.focus();
                        },
                        close() {
                            clearTimeout(this.timer);
                            this.request++;
                            this.loading = false;
                            this.open = false;
                            this.q = '';
                        },
                    }">
                    <p class="app-pos-buyer-label" id="pos-buyer-label">Tipe pembeli</p>

                    <div class="app-pos-segment" role="group" aria-labelledby="pos-buyer-label">
                        <button type="button" x-on:click="useGeneral()" x-bind:aria-pressed="mode === 'general'">
                            Umum
                        </button>
                        <button type="button" x-on:click="useMember()" x-bind:aria-pressed="mode === 'member'">
                            Anggota Koperasi
                        </button>
                    </div>

                    <div class="app-pos-buyer-general" x-show="mode === 'general'">Umum</div>

                    <div class="app-pos-member" x-show="mode === 'member'" x-cloak x-on:click.outside="close()">
                        <x-filament::input.wrapper suffix-icon="heroicon-m-magnifying-glass">
                            <input type="text" x-ref="memberSearch" autocomplete="off" class="fi-input"
                                role="combobox" aria-controls="pos-member-list" x-bind:aria-expanded="open"
                                aria-label="Cari dan pilih anggota koperasi"
                                placeholder="Cari & pilih anggota koperasi..."
                                x-bind:value="open ? q : selectedName()"
                                x-on:click="openList()"
                                x-on:keydown.arrow-down.prevent="openList()"
                                x-on:input="type($event.target.value)"
                                x-on:keydown.enter.prevent="submit()"
                                x-on:keydown.escape.prevent="close(); $el.blur()"
                                x-on:keydown.tab="close()">
                        </x-filament::input.wrapper>

                        <ul class="app-pos-member-list" id="pos-member-list" role="listbox" x-show="open" x-cloak>
                            <template x-for="m in results" :key="m.id">
                                <li>
                                    <button type="button" role="option" x-on:click="pick(m)"
                                        x-bind:aria-selected="m.id === Number(memberId)">
                                        <span class="app-pos-member-name" x-text="m.name"></span>
                                        <span class="app-pos-member-contact" x-text="m.phone || m.number"></span>
                                    </button>
                                </li>
                            </template>
                            <li class="app-pos-member-none" x-show="results.length === 0"
                                x-text="loading ? 'Mencari...' : (q.trim() === '' ? 'Belum ada anggota aktif.' : 'Anggota tidak ditemukan.')"></li>
                            <li class="app-pos-member-none"
                                x-show="results.length === {{ \App\Livewire\Pos::MEMBER_SEARCH_LIMIT }}">
                                Hanya {{ \App\Livewire\Pos::MEMBER_SEARCH_LIMIT }} nama teratas. Ketik untuk mencari yang lain.
                            </li>
                        </ul>

                        <p class="app-pos-buyer-hint"
                            x-text="memberId ? 'Memakai harga anggota bila diisi di master produk.' : 'Belum ada anggota dipilih, harga reguler dipakai.'"></p>
                    </div>
                </div>
            </div>

            @if (count($order_items) === 0)
            <div class="app-pos-cart-empty">
                <x-filament::icon icon="heroicon-o-shopping-cart" class="mb-3 h-10 w-10" />
                <p class="font-medium">Keranjang kosong</p>
                <p class="text-sm">Scan barang atau pilih produk</p>
            </div>
            @else
                    @php
                        $hasDiscountInput = trim((string) $discount_percent_input) !== '' || trim((string) $discount_amount_input) !== '';
                        $shouldOpenDiscount = $applied_discount_amount > 0 || $hasDiscountInput;
                        $cartLinesForAlpine = collect($order_items)->map(function ($item, $index) {
                            $disc = (float) ($item['discount_per_item'] ?? 0);
                            $unitId = (int) ($item['product_unit_id'] ?? 0);

                            return [
                                'lineKey' => $item['product_id'].'-'.$unitId,
                                'index' => $index,
                                'name' => $item['name'] ?? '',
                                'imageUrl' => $item['image_display_url']
                                    ?? ($item['image_url']
                                        ? \App\Support\MediaUrl::fromKey($item['image_url'])
                                        : asset('assets/icons/ic-cube.png')),
                                'price' => (float) ($item['price'] ?? 0),
                                'qty' => (int) ($item['quantity'] ?? 0),
                                'discountInput' => $disc > 0 ? number_format($disc, 0, '', '.') : '',
                            ];
                        })->values()->all();
                    @endphp
                    <div
                        class="app-pos-cart-body" x-data="posCartPricing(@js([
                            'discountOpen' => $shouldOpenDiscount,
                            'lines' => $cartLinesForAlpine,
                            'discountPercentInput' => $discount_percent_input,
                            'discountAmountInput' => $discount_amount_input,
                            'defaultImageUrl' => asset('assets/icons/ic-cube.png'),
                        ]))"
                        x-init="bootstrap($wire)"
                        x-on:keydown.window.f4.prevent="if (! $wire.showCheckoutModal && ! $wire.showConfirmationModal) openCheckout($wire)"
                    >
                <div class="app-pos-lines">
                    <template x-for="(line, index) in lines" :key="line.lineKey">
                        <div class="app-pos-line" x-data="{ showDiscount: false }">
                            <div class="app-pos-line-image app-pos-placeholder">
                                <x-filament::icon icon="heroicon-o-cube" class="h-5 w-5" x-show="line.imageUrl === defaultImageUrl" />
                                <img x-bind:src="line.imageUrl" x-bind:alt="line.name" x-show="line.imageUrl !== defaultImageUrl"
                                    class="h-full w-full rounded-lg object-cover">
                            </div>
                            <div class="min-w-0">
                                <h4 class="app-pos-line-name" x-text="line.name"></h4>
                                <p class="app-pos-line-meta">
                                    Rp <span x-text="formatDisplay(line.price)"></span>
                                    <button type="button" class="app-pos-link" x-on:click="showDiscount = ! showDiscount"
                                        x-show="! line.discountInput">Diskon</button>
                                </p>
                            </div>
                            <div class="app-pos-line-total">
                                Rp <span x-text="formatDisplay(lineSubtotal(line))"></span>
                            </div>
                            <div class="app-pos-line-discount" x-show="showDiscount || line.discountInput" x-cloak>
                                <label>Diskon / unit (Rp)</label>
                                <input type="text" inputmode="numeric"
                                    x-bind:value="line.discountInput"
                                    x-on:input="onLineDiscountInput(line, $event)"
                                    x-on:blur="syncLineDiscount($wire, index)"
                                    x-on:keydown.enter.prevent="syncLineDiscount($wire, index)"
                                    placeholder="0">
                            </div>
                            <div class="app-pos-qty">
                                <button type="button" aria-label="Kurangi jumlah"
                                    x-on:click="adjustLineQty($wire, index, -1)">−</button>
                                <input type="number" min="1" inputmode="numeric" aria-label="Jumlah"
                                    x-bind:value="line.qty"
                                    x-on:input="onLineQtyInput(index, $event)"
                                    x-on:blur="syncLineQty($wire, index)"
                                    x-on:keydown.enter.prevent="syncLineQty($wire, index)">
                                <button type="button" aria-label="Tambah jumlah" class="app-pos-qty-plus"
                                    x-on:click="adjustLineQty($wire, index, 1)">+</button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="app-pos-summary">
                    <!-- Diskon (toggle) & ringkasan total -->
                    <div
                        class="space-y-3"
                    >
                        <div class="rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-900/30">
                            <div class="flex items-center justify-between gap-3">
                                <button
                                    type="button"
                                    class="flex min-w-0 flex-1 items-center justify-between gap-3 text-left"
                                    @click="discountOpen = !discountOpen"
                                    aria-controls="pos-discount-panel"
                                    :aria-expanded="discountOpen"
                                >
                                    <span class="flex items-center gap-2 min-w-0">
                                        <span class="text-sm font-semibold text-gray-800 dark:text-gray-200">Diskon</span>
                                        <span
                                            x-show="appliedDiscountAmount > 0"
                                            x-cloak
                                            class="shrink-0 rounded-md bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300"
                                        >
                                            Aktif
                                        </span>
                                    </span>
                                    <span class="flex shrink-0 text-gray-400 transition-transform duration-200" :class="{ 'rotate-180': discountOpen }">
                                        <x-filament::icon icon="heroicon-m-chevron-down" class="h-5 w-5" />
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    x-on:click="clearDiscount($wire)"
                                    class="shrink-0 text-xs font-medium text-primary-600 hover:underline dark:text-primary-400"
                                    x-show="discountOpen"
                                    x-cloak
                                >
                                    Hapus
                                </button>
                            </div>

                            <div
                                id="pos-discount-panel"
                                class="mt-3"
                                x-show="discountOpen"
                                x-cloak
                                x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0 -translate-y-1"
                                x-transition:enter-end="opacity-100 translate-y-0"
                            >
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs text-gray-500 dark:text-gray-400 mb-1">Persen (%)</label>
                                        <input type="text" inputmode="decimal"
                                            x-bind:value="discountPercentInput"
                                            x-on:input="onPercentInput($event)"
                                            x-on:blur="syncTransactionDiscount($wire)"
                                            x-on:keydown.enter.prevent="syncTransactionDiscount($wire)"
                                            placeholder="0"
                                            class="w-full px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                                    </div>
                                    <div>
                                        <label class="block text-xs text-gray-500 dark:text-gray-400 mb-1">Nominal (Rp)</label>
                                        <input type="text"
                                            inputmode="numeric"
                                            x-bind:value="discountAmountInput"
                                            x-on:input="onRupiahInput('discountAmountInput', $event)"
                                            x-on:blur="syncTransactionDiscount($wire)"
                                            x-on:keydown.enter.prevent="syncTransactionDiscount($wire)"
                                            placeholder="0"
                                            class="w-full px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm">
                                    </div>
                                </div>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">
                                    Jika diisi keduanya, <strong>nominal</strong> yang dipakai.
                                </p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                    Subtotal di bawah sudah <strong>setelah diskon per item</strong> (jika ada).
                                </p>
                            </div>
                        </div>

                        <div class="space-y-2 text-sm">
                            <div class="flex justify-between text-gray-600 dark:text-gray-400">
                                <span>Subtotal</span>
                                <span>Rp <span x-text="formatDisplay(cartSubtotal)"></span></span>
                            </div>
                            <div
                                x-show="appliedDiscountAmount > 0"
                                x-cloak
                                class="flex justify-between text-amber-700 dark:text-amber-400"
                            >
                                <span>
                                    Diskon
                                    <span
                                        x-show="appliedDiscountPercent !== null"
                                        x-cloak
                                        x-text="'(' + formatPercent(appliedDiscountPercent) + '%)'"
                                    ></span>
                                </span>
                                <span>− Rp <span x-text="formatDisplay(appliedDiscountAmount)"></span></span>
                            </div>
                            <div class="flex justify-between items-center pt-2 border-t border-gray-200 dark:border-gray-600">
                                <span class="text-lg font-medium text-gray-600 dark:text-gray-400">Total bayar</span>
                                <span class="text-2xl font-bold text-gray-800 dark:text-white">
                                    Rp <span x-text="formatDisplay(grandTotal)"></span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <x-filament::button size="xl" icon="heroicon-m-banknotes" class="w-full"
                        x-on:click="openCheckout($wire)" x-bind:disabled="checkoutLoading">
                        <span x-text="checkoutLoading ? 'Memproses...' : 'Bayar (F4)'">Bayar (F4)</span>
                    </x-filament::button>
                </div>
            </div>
            @endif
        </div>
    </div>

    <!-- Checkout Modal -->
    @if ($showCheckoutModal)
    <div wire:ignore.self
        x-data
        x-on:keydown.escape.window="$wire.closeCheckoutModal()"
        class="app-pos-overlay">
        <div
            class="app-pos-dialog max-w-2xl">
            <div class="p-6">
                <form wire:key="pos-payment-{{ $is_cash ? 'cash' : 'non-cash' }}"
                    @if ($is_cash)
                    x-data="{
                        grandTotal: {{ (float) $grand_total }},
                        cashInput: @js($cash_received),
                        payLoading: false,
                        formatCurrency(digits) {
                            if (! digits) return '';
                            return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                        },
                        formatDisplayAmount(amount) {
                            const abs = Math.abs(Math.round(amount));
                            const formatted = this.formatCurrency(String(abs));
                            return amount < 0 ? '-' + formatted : formatted;
                        },
                        get cashNumeric() {
                            const clean = String(this.cashInput).replace(/\./g, '').replace(/\D/g, '');
                            if (clean === '') return 0;
                            const parsed = parseInt(clean, 10);
                            return Number.isNaN(parsed) ? 0 : parsed;
                        },
                        get changeAmount() {
                            return this.cashNumeric - this.grandTotal;
                        },
                        get canPay() {
                            if (this.grandTotal <= 0) return true;
                            return String(this.cashInput).trim() !== '' && this.changeAmount >= 0;
                        },
                        onCashInput(event) {
                            const raw = event.target.value.replace(/\./g, '').replace(/\D/g, '');
                            this.cashInput = raw === '' ? '' : this.formatCurrency(raw);
                            event.target.value = this.cashInput;
                        },
                        async syncToLivewire() {
                            await $wire.syncCashReceived(this.cashInput);
                        },
                        setQuickAmount(amount) {
                            this.cashInput = this.formatCurrency(String(amount));
                        },
                        async handleSubmit() {
                            if (this.payLoading || ! this.canPay) {
                                return;
                            }

                            this.payLoading = true;

                            try {
                                await $wire.checkout(this.cashInput);
                            } finally {
                                this.payLoading = false;
                            }
                        },
                    }"
                    x-on:submit.prevent="handleSubmit()"
                    @else
                    wire:submit="checkout"
                    @endif
                >
                    <h2 class="app-pos-dialog-title">Pembayaran</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="col-span-1">
                            <!-- Total Belanja Display -->
                            <div class="app-pos-stat app-pos-stat-primary mb-4">
                                <div class="text-xs opacity-90 flex justify-between">
                                    <span>Subtotal</span>
                                    <span>Rp {{ number_format($total_price, 0, ',', '.') }}</span>
                                </div>
                                @if ($applied_discount_amount > 0)
                                <div class="text-xs opacity-90 flex justify-between">
                                    <span>Diskon</span>
                                    <span>− Rp {{ number_format($applied_discount_amount, 0, ',', '.') }}</span>
                                </div>
                                @endif
                                <div class="app-pos-stat-label">Total bayar</div>
                                <div class="app-pos-stat-value">
                                    Rp {{ number_format($grand_total, 0, ',', '.') }}
                                </div>
                            </div>

                            <!-- Pembeli: satu sumber di panel Keranjang -->
                            <div class="app-pos-box mb-4">
                                <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Pembeli
                                </p>
                                @if ($member_id)

                                    <p class="mt-1 text-sm font-semibold text-gray-900 dark:text-white">
                                        {{ $selectedMember['name'] ?? 'Anggota' }}
                                        @if ($selectedMember)
                                            <span class="font-normal text-gray-600 dark:text-gray-300">—
                                                {{ $selectedMember['number'] }}</span>
                                        @endif
                                    </p>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Harga mengikuti pengaturan anggota.
                                        Ubah pembeli di panel <strong>Keranjang</strong>.</p>
                                @else
                                    <p class="mt-1 text-sm text-gray-800 dark:text-gray-200">Umum (non-anggota)</p>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Pilih <strong>Anggota Koperasi</strong>
                                        di panel Keranjang bila perlu harga khusus.</p>
                                @endif
                                <button type="button" wire:click="$set('showCheckoutModal', false)"
                                    class="app-pos-link mt-3">
                                    ← Kembali ke keranjang untuk ubah pembeli
                                </button>
                                @error('member_id')
                                    <span class="app-pos-error">{{ $message }}</span>
                                @enderror
                            </div>

                            <!-- Customer Name -->
                            <div class="mb-4 {{ $member_id ? 'hidden' : '' }}">
                                <label class="app-pos-label">
                                    Nama Customer
                                </label>
                                <input type="text" wire:model="name"
                                    class="app-pos-input"
                                    placeholder="Masukkan nama customer">
                            </div>

                            <!-- Payment Method -->
                            <div class="mb-4">
                                <label class="app-pos-label">
                                    Metode Pembayaran
                                </label>
                                <select wire:model.live="payment_method_id"
                                    class="app-pos-input"
                                    required>
                                    <option value="">Pilih metode pembayaran</option>
                                    @foreach ($payment_methods as $method)
                                    <option value="{{ $method['id'] }}">{{ $method['name'] }}</option>
                                    @endforeach
                                </select>
                                @error('payment_method_id')
                                <span class="app-pos-error">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>
                        <div class="col-span-1">
                            <!-- Change Display -->
                            <div class="mb-4">
                                <div class="app-pos-stat">
                                    <div class="app-pos-stat-label">Kembalian</div>
                                    <div class="app-pos-stat-value">
                                        @if ($is_cash)
                                            <span x-text="'Rp ' + formatDisplayAmount(changeAmount)"></span>
                                        @else
                                            Rp {{ number_format($change, 0, ',', '.') }}
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- Cash Received (Only for Cash Payment) -->
                            @if ($is_cash)
                            <div class="mb-4">
                                <label class="app-pos-label">
                                    Nominal Bayar
                                </label>
                                <div class="relative">
                                    <span
                                        class="absolute left-4 top-1/2 transform -translate-y-1/2 text-gray-500 dark:text-gray-400 font-medium">
                                        Rp
                                    </span>
                                    <input type="text"
                                        x-bind:value="cashInput"
                                        x-on:input="onCashInput($event)"
                                        x-on:blur="syncToLivewire()"
                                        x-on:keydown.enter.prevent="handleSubmit()"
                                        x-init="$nextTick(() => { $el.focus(); $el.select(); })"
                                        class="app-pos-input app-pos-input-money"
                                        placeholder="0" required autocomplete="off" inputmode="numeric">
                                    @error('cash_received')
                                    <span class="app-pos-error">{{ $message }}</span>
                                    @enderror
                                </div>

                                <!-- Quick Cash Buttons -->
                                <div class="grid grid-cols-3 gap-2 mt-3">
                                    @if ($grand_total > 0)
                                    <button type="button"
                                        x-on:click="setQuickAmount({{ (int) $grand_total }})"
                                        class="app-pos-quick app-pos-quick-exact col-span-3">
                                        Uang pas (Rp {{ number_format($grand_total, 0, ',', '.') }})
                                    </button>
                                    @endif
                                    @foreach ($this->quickCashAmounts() as $amount)
                                    <button type="button" wire:key="pos-quick-{{ $amount }}"
                                        x-on:click="setQuickAmount({{ $amount }})"
                                        class="app-pos-quick">
                                        {{ number_format($amount, 0, ',', '.') }}
                                    </button>
                                    @endforeach
                                </div>
                            </div>
                            @else
                            <!-- Non-Cash Payment Info -->
                            <div class="app-pos-box mb-4 flex items-center gap-3">
                                <x-filament::icon icon="heroicon-o-information-circle" class="h-6 w-6 shrink-0" />
                                <span class="text-sm">Pembayaran non-tunai akan diproses sesuai nominal total belanja</span>
                            </div>
                            @endif
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex gap-3">
                        <button type="button"
                            wire:click="closeCheckoutModal"
                            @if ($is_cash)
                            x-bind:disabled="payLoading"
                            @else
                            wire:loading.attr="disabled"
                            wire:target="checkout"
                            @endif
                            class="app-pos-btn app-pos-btn-gray flex-1">
                            Batal
                        </button>
                        <button type="submit"
                            @if ($is_cash)
                            x-bind:disabled="!canPay || payLoading"
                            @else
                            wire:loading.attr="disabled"
                            wire:target="checkout"
                            x-init="$nextTick(() => $el.focus())"
                            @endif
                            class="app-pos-btn app-pos-btn-primary flex-1">
                            @if ($is_cash)
                            <span x-show="!payLoading">Bayar</span>
                            <span x-show="payLoading" x-cloak>Memproses...</span>
                            @else
                            <span wire:loading.remove wire:target="checkout">Bayar</span>
                            <span wire:loading wire:target="checkout">Memproses...</span>
                            @endif
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
    <!-- Payment Confirmation Modal -->
    @if ($showConfirmationModal)
    {{-- Mulai mengetik atau memindai langsung menutup layar ini: karakternya masuk ke kolom pencarian. --}}
    <div wire:ignore.self
        x-data="{
            next() {
                document.getElementById('pos-search')?.focus();
                this.$wire.finishTransaction();
            },
            onKey(event) {
                if (event.key === 'Escape') {
                    this.next();
                    return;
                }
                if (event.key.length === 1 && event.key !== ' ' && ! event.ctrlKey && ! event.metaKey && ! event.altKey) {
                    this.next();
                }
            },
        }"
        x-on:keydown.window="onKey($event)"
        class="app-pos-overlay">
        <div
            class="app-pos-dialog max-w-md">
            <div class="p-6">
                <div class="app-pos-success-icon">
                    <x-filament::icon icon="heroicon-o-check" class="h-6 w-6" />
                </div>

                <h3 class="app-pos-dialog-title text-center">
                    Pembayaran Berhasil!
                </h3>

                <p class="text-gray-600 dark:text-white text-center mb-6">
                    Transaksi telah berhasil diproses
                </p>

                @php
                $order = $orderToPrint ? \App\Models\PosTransaction::find($orderToPrint) : null;
                @endphp

                @if ($order)
                <div class="app-pos-stat mb-4">
                    <div class="app-pos-stat-label">Kembalian</div>
                    <div class="app-pos-stat-value">Rp {{ number_format($order->change_amount, 0, ',', '.') }}</div>
                </div>
                @endif

                <!-- Transaction Summary -->
                <div class="app-pos-box mb-4">
                    <div class="space-y-2 text-sm">
                        @if ($order)
                        <div class="flex justify-between">
                            <span class="text-gray-600 dark:text-gray-400">No. Transaksi</span>
                            <span
                                class="font-medium text-gray-800 dark:text-white">{{ $order->transaction_number }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600 dark:text-gray-400">Subtotal</span>
                            <span class="font-medium text-gray-800 dark:text-white">Rp
                                {{ number_format($order->subtotal, 0, ',', '.') }}</span>
                        </div>
                        @if ((float) ($order->discount_amount ?? 0) > 0)
                        <div class="flex justify-between">
                            <span class="text-gray-600 dark:text-gray-400">Diskon</span>
                            <span class="font-medium text-amber-700 dark:text-amber-400">− Rp
                                {{ number_format($order->discount_amount, 0, ',', '.') }}</span>
                        </div>
                        @endif
                        <div class="flex justify-between">
                            <span class="text-gray-600 dark:text-gray-400">Total</span>
                            <span class="font-medium text-gray-800 dark:text-white">Rp
                                {{ number_format($order->total_amount, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600 dark:text-gray-400">Dibayar</span>
                            <span class="font-medium text-gray-800 dark:text-white">Rp
                                {{ number_format($order->cash_received, 0, ',', '.') }}</span>
                        </div>
                        @endif

                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <button type="button" wire:click="{{ $print_via_bluetooth ? 'printBluetooth' : 'printLocalKabel' }}"
                        x-on:click="$refs.newTransaction.focus()"
                        x-on:keydown.window.f9.prevent="$el.click()"
                        wire:loading.attr="disabled" wire:target="printBluetooth, printLocalKabel"
                        class="app-pos-btn app-pos-btn-gray">
                        <x-filament::icon icon="heroicon-m-printer" class="h-5 w-5" />
                        <span>Cetak struk (F9)</span>
                    </button>

                    <button type="button" x-ref="newTransaction" x-on:click="next()" x-init="$nextTick(() => $el.focus())"
                        class="app-pos-btn app-pos-btn-primary">
                        <x-filament::icon icon="heroicon-m-plus" class="h-5 w-5" />
                        <span>Transaksi baru (Enter)</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>