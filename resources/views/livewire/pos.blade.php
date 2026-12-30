<div class="app-pos">
    @if ($closedShift)
    @include('filament.pos.shift-closed')
    @elseif (! $activeShift)
    @include('filament.pos.open-shift')
    @else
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

            @if ($consignmentNotice)
            <p class="app-pos-consignment-notice" role="status">
                <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-5 w-5 shrink-0" />
                <span>{{ $consignmentNotice }}</span>
            </p>
            @endif

            <div class="app-pos-scroll">
                @php $lowStockThreshold = \App\Models\Product::lowStockThreshold(); @endphp
                @if ($products->isNotEmpty())
                <div class="app-pos-cards">
                    @foreach ($products as $item)
                    @php
                        $stock = $sellable[$item->id];
                        $isLowStock = ! $item->is_weighed && $stock > 0 && $stock <= $lowStockThreshold;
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
                                Rp {{ number_format($this->posDisplayUnitPrice($item), 0, ',', '.') }}{{ $item->is_weighed ? '/kg' : '' }}
                            </p>
                            <span class="app-pos-card-stock" title="Stok">{{ $item->is_consignment && $stock <= 0 && $item->stock_quantity > 0 ? 'kedaluwarsa' : 'stok '.\App\Support\ConsignmentQuantity::number($item, $stock).($item->is_weighed ? ' kg' : '') }}</span>
                        </div>
                        @if ($isLowStock)
                        <span class="app-pos-ribbon" aria-label="Stok menipis"><span>Stok Menipis</span></span>
                        @endif
                        @if ($member_id && $item->member_selling_price !== null)
                        <span class="app-pos-ribbon app-pos-ribbon-left app-pos-ribbon-member" aria-label="Harga anggota"><span>Harga Anggota</span></span>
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
                    <span wire:key="pos-clear-cart">{{ $this->clearCartAction }}</span>
                    @endif
                </div>

                <div class="app-pos-shift-info">
                    <x-filament::icon icon="heroicon-m-clock" class="h-4 w-4" />
                    <span>Shift sejak {{ $activeShift['opened_at'] }} · Modal Rp {{ $this->formatNumber($activeShift['opening_cash']) }}</span>
                    <span class="ml-auto" wire:key="pos-credit-payment">{{ $this->receiveCreditPaymentAction }}</span>
                    <span wire:key="pos-return-consignment">{{ $this->returnConsignmentAction }}</span>
                    <span wire:key="pos-close-shift">{{ $this->closeShiftAction }}</span>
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
                                        <span class="app-pos-member-contact" x-text="m.number"></span>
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
                                'lineKey' => $item['line_key'] ?? $item['product_id'].'-'.$unitId,
                                'isWeighed' => (bool) ($item['is_weighed'] ?? false),
                                'index' => $index,
                                'name' => $item['name'] ?? '',
                                'imageUrl' => $item['image_display_url']
                                    ?? ($item['image_url']
                                        ? \App\Support\MediaUrl::fromKey($item['image_url'])
                                        : asset('assets/icons/ic-cube.png')),
                                'unitLabel' => $item['unit_label'] ?? null,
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
                        <div class="app-pos-line" x-data="{ showDiscount: false, imageBroken: false }">
                            <div class="app-pos-line-image">
                                <x-filament::icon icon="heroicon-o-cube" class="app-pos-line-icon"
                                    x-show="line.imageUrl === defaultImageUrl || imageBroken" />
                                <img x-bind:src="line.imageUrl" x-bind:alt="line.name" loading="lazy"
                                    x-show="line.imageUrl !== defaultImageUrl && ! imageBroken"
                                    x-on:error="imageBroken = true">
                            </div>
                            <div class="min-w-0">
                                <h4 class="app-pos-line-name" x-text="line.name"></h4>
                                <p class="app-pos-line-meta">
                                    <span>Rp <span x-text="formatDisplay(line.price)"></span><template x-if="line.unitLabel"><span> / <span x-text="line.unitLabel"></span></span></template></span>
                                    <button type="button" class="app-pos-link" x-on:click="showDiscount = ! showDiscount"
                                        x-show="! line.discountInput">Diskon item</button>
                                </p>
                            </div>
                            <div class="app-pos-line-total">
                                Rp <span x-text="formatDisplay(lineSubtotal(line))"></span>
                            </div>
                            <div class="app-pos-line-controls">
                                {{-- Satu penimbangan satu baris: beratnya tidak diubah, hanya bisa dihapus lalu ditimbang ulang. --}}
                                <button type="button" class="app-pos-link" x-show="line.isWeighed" x-cloak
                                    x-on:click="$wire.syncLineQuantity(index, 0)">Hapus</button>
                                <div class="app-pos-qty" x-show="! line.isWeighed">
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
                                <label class="app-pos-line-discount" x-show="showDiscount || line.discountInput" x-cloak>
                                    <span>Diskon/unit Rp</span>
                                    <input type="text" inputmode="numeric" aria-label="Diskon per unit (Rp)"
                                        x-bind:value="line.discountInput"
                                        x-on:input="onLineDiscountInput(line, $event)"
                                        x-on:blur="syncLineDiscount($wire, index)"
                                        x-on:keydown.enter.prevent="syncLineDiscount($wire, index)"
                                        placeholder="0">
                                </label>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="app-pos-summary">
                    <!-- Diskon (toggle) & ringkasan total -->
                    <div
                        class="space-y-3"
                    >
                        <div class="rounded-xl px-3 py-2 transition"
                            :class="discountOpen || appliedDiscountAmount > 0
                                ? 'border border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900/30'
                                : 'border border-dashed border-gray-300 dark:border-gray-600'">
                            <div class="flex items-center justify-between gap-3">
                                <button
                                    type="button"
                                    class="flex min-w-0 flex-1 items-center justify-between gap-3 text-left"
                                    @click="discountOpen = !discountOpen"
                                    aria-controls="pos-discount-panel"
                                    :aria-expanded="discountOpen"
                                >
                                    <span class="flex items-center gap-2 min-w-0">
                                        <span class="text-sm font-semibold text-gray-800 dark:text-gray-200"
                                            x-text="discountOpen || appliedDiscountAmount > 0 ? 'Diskon transaksi' : '+ Tambah diskon transaksi'">Diskon transaksi</span>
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
                                    Isi salah satu: persen atau nominal. Dihitung setelah diskon item.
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
    @endif

    <!-- Checkout Modal -->
    @if ($showCheckoutModal)
    <div wire:ignore.self
        x-data="{ connectionLost: false, hasOfflineCatalog: (window.PosOffline?.state.products ?? 0) > 0 }"
        x-on:pos-payment-connection-lost.window="connectionLost = true; hasOfflineCatalog = (window.PosOffline?.state.products ?? 0) > 0"
        x-on:keydown.escape.window="$wire.closeCheckoutModal()"
        class="app-pos-overlay">
        <div
            class="app-pos-dialog max-w-2xl">
            <div class="app-pos-dialog-inner">
                <form wire:key="pos-payment-{{ $is_cash ? 'cash' : ($is_credit ? 'credit' : ($is_saving_balance ? 'saving' : 'non-cash')) }}" class="app-pos-dialog-form"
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
                        get hasInput() {
                            return String(this.cashInput).trim() !== '';
                        },
                        get shortfall() {
                            return this.hasInput && this.changeAmount < 0 ? -this.changeAmount : 0;
                        },
                        get canPay() {
                            if (this.grandTotal <= 0) return true;
                            return this.hasInput && this.changeAmount >= 0;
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
                                await posGuardPayment(() => $wire.checkout(this.cashInput));
                            } finally {
                                this.payLoading = false;
                            }
                        },
                    }"
                    x-on:submit.prevent="handleSubmit()"
                    @elseif ($is_saving_balance)
                    {{-- PIN hanya hidup di Alpine dan dikirim sekali lewat checkout(); tidak pernah menjadi properti Livewire. --}}
                    x-data="{ pin: '' }"
                    x-on:submit.prevent="(async () => { try { await posGuardPayment(() => $wire.checkout(null, pin)); } finally { pin = ''; } })()"
                    @else
                    x-on:submit.prevent="posGuardPayment(() => $wire.checkout())"
                    @endif
                >
                    {{-- Judul dan tombol aksi menempel (sticky); hanya isi di tengah yang di-scroll. --}}
                    <div class="app-pos-dialog-head">
                        <h2 class="app-pos-dialog-title">Pembayaran</h2>
                    </div>

                    <div class="app-pos-dialog-body">
                    {{-- Pembeli diatur di panel Keranjang; di sini cukup ringkasan dengan jalan pintas "Ubah". --}}
                    <div class="app-pos-buyer-line">
                        <x-filament::icon icon="heroicon-o-user-circle" class="h-5 w-5 shrink-0 text-gray-400" />
                        <p class="min-w-0 flex-1 truncate text-sm">
                            <span class="text-gray-500 dark:text-gray-400">Pembeli:</span>
                            @if ($member_id)
                                <strong>{{ $selectedMember['name'] ?? 'Anggota' }}</strong>
                                @if ($selectedMember)
                                    <span class="text-gray-500 dark:text-gray-400">· {{ $selectedMember['number'] }}</span>
                                @endif
                                <span class="text-gray-500 dark:text-gray-400">· harga anggota</span>
                            @else
                                <strong>Umum</strong> <span class="text-gray-500 dark:text-gray-400">(non-anggota)</span>
                            @endif
                        </p>
                        <button type="button" wire:click="$set('showCheckoutModal', false)" class="app-pos-link shrink-0">
                            Ubah
                        </button>
                    </div>
                    @error('member_id')
                        <span class="app-pos-error mb-2">{{ $message }}</span>
                    @enderror

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div class="col-span-1 space-y-4">
                            <!-- Total belanja -->
                            <div class="app-pos-stat app-pos-stat-primary">
                                @if ($applied_discount_amount > 0)
                                    <div class="flex justify-between text-xs opacity-90">
                                        <span>Subtotal</span>
                                        <span>Rp {{ number_format($total_price, 0, ',', '.') }}</span>
                                    </div>
                                    <div class="flex justify-between text-xs opacity-90">
                                        <span>Diskon</span>
                                        <span>− Rp {{ number_format($applied_discount_amount, 0, ',', '.') }}</span>
                                    </div>
                                @endif
                                <div class="app-pos-stat-label">Total bayar</div>
                                <div class="app-pos-stat-value">
                                    Rp {{ number_format($grand_total, 0, ',', '.') }}
                                </div>
                            </div>

                            <!-- Metode pembayaran: pilihan sedikit tampil sebagai tombol, banyak sebagai daftar -->
                            <div>
                                <label class="app-pos-label">Metode Pembayaran</label>
                                @php $visibleMethods = $this->visiblePaymentMethods(); @endphp
                                @if (count($visibleMethods) <= 4)
                                    <div class="app-pos-methods" role="radiogroup" aria-label="Metode pembayaran">
                                        @foreach ($visibleMethods as $method)
                                            <button type="button" role="radio" wire:key="pos-method-{{ $method['id'] }}"
                                                aria-checked="{{ (int) $payment_method_id === (int) $method['id'] ? 'true' : 'false' }}"
                                                wire:click="$set('payment_method_id', {{ $method['id'] }})"
                                                class="app-pos-method">
                                                <x-filament::icon
                                                    :icon="$method['is_cash'] ? 'heroicon-o-banknotes' : ($method['is_credit'] ? 'heroicon-o-clock' : (($method['is_saving_balance'] ?? false) ? 'heroicon-o-wallet' : 'heroicon-o-credit-card'))"
                                                    class="h-5 w-5" />
                                                <span>{{ $method['name'] }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @else
                                    <select wire:model.live="payment_method_id" class="app-pos-input" required>
                                        <option value="">Pilih metode pembayaran</option>
                                        @foreach ($visibleMethods as $method)
                                            <option value="{{ $method['id'] }}">{{ $method['name'] }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                @error('payment_method_id')
                                    <span class="app-pos-error">{{ $message }}</span>
                                @enderror
                            </div>

                            <!-- Nama pelanggan: hanya untuk pembeli umum, boleh dikosongkan -->
                            @unless ($member_id)
                                <div>
                                    <label class="app-pos-label">
                                        Nama pelanggan <span class="font-normal text-gray-500 dark:text-gray-400">(opsional)</span>
                                    </label>
                                    <input type="text" wire:model="name" class="app-pos-input" placeholder="Umum">
                                </div>
                            @endunless
                        </div>

                        <div class="col-span-1 space-y-4">
                            @if ($is_cash)
                                <!-- Nominal bayar, pecahan cepat, lalu kembalian -->
                                <div x-on:keydown.window="posQuickCashKeys($event, $el)">
                                    <label class="app-pos-label">Nominal Bayar</label>
                                    <div class="relative">
                                        <span
                                            class="absolute left-4 top-1/2 -translate-y-1/2 transform font-medium text-gray-500 dark:text-gray-400">
                                            Rp
                                        </span>
                                        <input type="text"
                                            x-bind:value="cashInput"
                                            x-on:input="onCashInput($event)"
                                            x-on:blur="syncToLivewire()"
                                            x-on:keydown.enter.prevent="$event.repeat || handleSubmit()"
                                            x-init="$nextTick(() => { $el.focus(); $el.select(); })"
                                            class="app-pos-input app-pos-input-money"
                                            placeholder="0" required autocomplete="off" inputmode="numeric">
                                        @error('cash_received')
                                            <span class="app-pos-error">{{ $message }}</span>
                                        @enderror
                                    </div>

                                    <div class="mt-3 grid grid-cols-3 gap-2">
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

                                <!-- Kembalian tidak pernah minus: kurang ditampilkan sebagai peringatan -->
                                <div class="app-pos-stat"
                                    x-bind:class="{ 'app-pos-stat-ok': hasInput && shortfall === 0, 'app-pos-stat-warn': shortfall > 0 }">
                                    <div class="app-pos-stat-label" x-text="shortfall > 0 ? 'Uang kurang' : 'Kembalian'">Kembalian</div>
                                    <div class="app-pos-stat-value"
                                        x-text="'Rp ' + formatDisplayAmount(! hasInput ? 0 : (shortfall > 0 ? shortfall : changeAmount))">
                                        Rp 0
                                    </div>
                                </div>
                            @elseif ($is_credit && $memberCredit)
                                {{-- Belanja kredit: tampilkan limit agar kasir dan anggota tahu sisa limit sebelum konfirmasi. --}}
                                @php $exceedsLimit = $grand_total > $memberCredit['available']; @endphp
                                <dl class="app-pos-box app-pos-credit-summary text-sm">
                                    <div class="flex justify-between"><dt>Limit</dt><dd>Rp {{ number_format($memberCredit['limit'], 0, ',', '.') }}</dd></div>
                                    <div class="flex justify-between"><dt>Terpakai</dt><dd>Rp {{ number_format($memberCredit['used'], 0, ',', '.') }}</dd></div>
                                    <div class="flex justify-between font-semibold"><dt>Sisa limit</dt><dd>Rp {{ number_format($memberCredit['available'], 0, ',', '.') }}</dd></div>
                                    <div class="flex justify-between"><dt>Jatuh tempo</dt><dd>{{ \Illuminate\Support\Carbon::parse($memberCredit['next_due_date'])->translatedFormat('d M Y') }}</dd></div>
                                </dl>
                                @if ($exceedsLimit)
                                    <div class="app-pos-box text-sm text-warning-700 dark:text-warning-400" role="alert">
                                        Belanja melewati sisa limit Rp {{ number_format($grand_total - $memberCredit['available'], 0, ',', '.') }}.
                                        @if ($canApproveOverLimit)
                                            Isi alasan bila Anda menyetujui penjualan ini.
                                        @else
                                            Minta pengurus toko menyetujui penjualan ini, atau kurangi belanja.
                                        @endif
                                    </div>
                                    @if ($canApproveOverLimit)
                                        <div>
                                            <label class="app-pos-label" for="pos-credit-override">Alasan persetujuan lewat limit</label>
                                            <textarea id="pos-credit-override" wire:model="credit_override_reason" rows="2" maxlength="500"
                                                class="app-pos-input" placeholder="Contoh: kebutuhan hajatan, disetujui Ketua"></textarea>
                                        </div>
                                    @endif
                                @else
                                    <p class="text-xs text-gray-500 dark:text-gray-400">
                                        Sisa limit setelah belanja: Rp {{ number_format($memberCredit['available'] - $grand_total, 0, ',', '.') }}. Tidak ada uang yang diterima.
                                    </p>
                                @endif
                            @elseif ($is_saving_balance && $savingBalance)
                                {{-- Saldo simpanan: anggota memasukkan PIN sendiri; kasir tidak melihat atau mengetiknya. --}}
                                @php $savingAccounts = $savingBalance['accounts']; @endphp
                                <div class="app-pos-box space-y-3 text-sm">
                                    <p>Saldo simpanan <strong>{{ $selectedMember['name'] ?? 'Anggota' }}</strong> dipotong Rp {{ number_format($grand_total, 0, ',', '.') }}. Tidak ada uang yang diterima.</p>

                                    @if (! $savingBalance['has_pin'])
                                        <p class="text-warning-700 dark:text-warning-400" role="alert">Anggota belum mengatur PIN pembayaran. Minta anggota mengaturnya di aplikasi, atau pilih metode lain.</p>
                                    @elseif ($savingBalance['is_locked'])
                                        <p class="text-warning-700 dark:text-warning-400" role="alert">PIN anggota sedang terkunci karena terlalu banyak percobaan salah. Pilih metode lain atau minta admin membuka kuncinya.</p>
                                    @else
                                        @if (count($savingAccounts) > 1)
                                            <div>
                                                <label class="app-pos-label" for="pos-saving-account">Rekening simpanan</label>
                                                <select id="pos-saving-account" wire:model.live="saving_account_id" class="app-pos-input">
                                                    <option value="">Pilih rekening</option>
                                                    @foreach ($savingAccounts as $savingAccount)
                                                        <option value="{{ $savingAccount['id'] }}" @disabled($savingAccount['usable'] < $grand_total)>
                                                            {{ $savingAccount['name'] }} — bisa dipakai Rp {{ number_format($savingAccount['usable'], 0, ',', '.') }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        @else
                                            <p>{{ $savingAccounts[0]['name'] }} — bisa dipakai Rp {{ number_format($savingAccounts[0]['usable'], 0, ',', '.') }}</p>
                                        @endif
                                        @error('saving_account_id')
                                            <span class="app-pos-error">{{ $message }}</span>
                                        @enderror

                                        <div>
                                            <label class="app-pos-label" for="pos-payment-pin">PIN pembayaran anggota</label>
                                            <input id="pos-payment-pin" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="6"
                                                autocomplete="off" x-model="pin" x-init="$nextTick(() => $el.focus())"
                                                x-on:input="pin = pin.replace(/\D/g, '').slice(0, 6)"
                                                class="app-pos-input tracking-widest" placeholder="••••••">
                                            @error('payment_pin')
                                                <span class="app-pos-error">{{ $message }}</span>
                                            @enderror
                                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Serahkan perangkat kepada anggota untuk mengetik PIN-nya sendiri.</p>
                                        </div>
                                    @endif
                                </div>
                            @else
                                <div class="app-pos-box flex items-center gap-3">
                                    <x-filament::icon icon="heroicon-o-information-circle" class="h-6 w-6 shrink-0" />
                                    <span class="text-sm">Pembayaran non-tunai akan diproses sesuai nominal total belanja</span>
                                </div>
                                @php $selectedMethod = collect($payment_methods)->firstWhere('id', (int) $payment_method_id); @endphp
                                @if (filled($selectedMethod['qr_url'] ?? null))
                                    {{-- QRIS ditampilkan agar pembeli bisa memindai langsung dari layar kasir. --}}
                                    <div class="app-pos-qris">
                                        <img src="{{ $selectedMethod['qr_url'] }}" alt="QRIS {{ $selectedMethod['name'] }}">
                                        @if (filled($selectedMethod['merchant_name'] ?? null))
                                            <p class="app-pos-qris-name">{{ $selectedMethod['merchant_name'] }}</p>
                                        @endif
                                        <p class="app-pos-qris-hint">Pindai untuk membayar Rp {{ number_format($grand_total, 0, ',', '.') }}</p>
                                    </div>
                                @endif
                            @endif
                        </div>
                    </div>

                    </div>

                    <!-- Tombol aksi -->
                    <div class="app-pos-dialog-foot">
                    {{-- Server tak terjangkau saat membayar: tawarkan lanjut di kasir offline agar pelanggan tidak menunggu. --}}
                    <div x-show="connectionLost" x-cloak class="app-pos-connection-lost" role="alert">
                        <p>
                            <strong>Koneksi ke server terputus.</strong>
                            <span x-show="hasOfflineCatalog">Simpan transaksi ini di perangkat, nanti dikirim otomatis saat online. Bila ternyata sudah tercatat di server, cek riwayat agar tidak ganda.</span>
                            <span x-show="! hasOfflineCatalog">Katalog offline belum tersedia di perangkat ini, jadi transaksi belum bisa disimpan offline.</span>
                        </p>
                        <button type="button" x-show="hasOfflineCatalog"
                            x-on:click="connectionLost = false; window.dispatchEvent(new CustomEvent('pos-offline-takeover'))"
                            class="app-pos-btn app-pos-btn-primary">
                            Simpan sebagai transaksi offline
                        </button>
                    </div>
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
                            @if ($is_saving_balance)
                            x-bind:disabled="pin.length !== 6 || ! @js((bool) ($savingBalance['has_pin'] ?? false) && ! ($savingBalance['is_locked'] ?? false))"
                            @else
                            x-init="$nextTick(() => $el.focus())"
                            @endif
                            @endif
                            class="app-pos-btn app-pos-btn-primary app-pos-btn-pay flex-[2]">
                            @if ($is_cash)
                                <span x-show="!payLoading">Bayar Rp {{ number_format($grand_total, 0, ',', '.') }}</span>
                                <span x-show="payLoading" x-cloak>Memproses...</span>
                            @else
                                <span wire:loading.remove wire:target="checkout">{{ $is_credit ? 'Konfirmasi kredit' : 'Bayar' }} Rp {{ number_format($grand_total, 0, ',', '.') }}</span>
                                <span wire:loading wire:target="checkout">Memproses...</span>
                            @endif
                        </button>
                    </div>
                    <p class="mt-2 text-center text-xs text-gray-400">{{ $is_cash ? 'Panah bawah untuk pilih nominal · ' : '' }}Enter untuk membayar · Esc untuk batal</p>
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
                $order = $orderToPrint ? \App\Models\PosTransaction::with('receivable')->find($orderToPrint) : null;
                @endphp

                @if ($order?->receivable)
                <div class="app-pos-stat mb-4">
                    <div class="app-pos-stat-label">KREDIT · jatuh tempo {{ $order->receivable->due_date->translatedFormat('d M Y') }}</div>
                    <div class="app-pos-stat-value">Rp {{ number_format($order->receivable->amount, 0, ',', '.') }}</div>
                </div>
                @elseif ($order)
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
                    <button type="button" wire:click="printBluetooth"
                        x-on:click="$refs.newTransaction.focus()"
                        x-on:keydown.window.f9.prevent="$el.click()"
                        wire:loading.attr="disabled" wire:target="printBluetooth"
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

    <x-filament-actions::modals />
</div>