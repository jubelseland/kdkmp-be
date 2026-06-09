<div class="min-h-screen p-2 lg:p-6" style="font-family: 'Poppins'">
    <div class="max-w-[1600px] mx-auto">
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <!-- Main Products Section -->
            <div class="xl:col-span-2">
                <!-- Header Section -->
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-lg p-6 mb-6">
                    <!-- Search Controls -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="relative">
                            <svg class="absolute left-4 top-1/2 transform -translate-y-1/2 w-5 h-5 text-gray-400"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                            <input wire:model.live.debounce.300ms='search' type="text"
                                placeholder="Cari nama atau SKU produk..."
                                class="w-full pl-12 pr-4 py-3 border-2 border-gray-200 rounded-xl bg-gray-50 dark:bg-gray-700 dark:border-gray-600 text-gray-900 dark:text-white focus:border-red-500 focus:ring-2 focus:ring-red-200 dark:focus:ring-red-800 transition-all duration-200">
                        </div>

                        <div class="flex gap-3">
                            <div class="relative flex-1">
                                <svg class="absolute left-4 top-1/2 transform -translate-y-1/2 w-5 h-5 text-gray-400"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z">
                                    </path>
                                </svg>
                                <input wire:model.live='barcode' type="text" placeholder="Scan barcode..." autofocus
                                    id="barcode"
                                    class="w-full pl-12 pr-4 py-3 border-2 border-gray-200 rounded-xl bg-gray-50 dark:bg-gray-700 dark:border-gray-600 text-gray-900 dark:text-white focus:border-red-500 focus:ring-2 focus:ring-red-200 dark:focus:ring-red-800 transition-all duration-200">
                            </div>
                            <x-filament::button x-data="" x-on:click="$dispatch('toggle-scanner')"
                                class="px-4 py-3 bg-white hover:bg-gray-100 border border-gray-200 text-black rounded-xl shadow-lg hover:shadow-xl transform hover:scale-105 transition-all duration-200">
                                <img src="{{ asset('assets/icons/ic-qrcode-scan.svg') }}" class="w-6 h-6" />
                            </x-filament::button>
                        </div>
                    </div>

                    {{-- MODAL SCAN CAMERA --}}
                <livewire:scanner-modal-component />
                </div>

                <!-- Categories Section -->
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-lg p-6 mb-6">
                    <div class="overflow-x-auto">
                        <div class="flex gap-3 pb-2 whitespace-nowrap">
                            @foreach ($categories as $item)
                            <button wire:click="setCategory({{ $item['id'] ?? null }})"
                                class="category-btn px-6 py-3 rounded-xl font-medium transition-all duration-300 transform hover:scale-105
                                    {{ $selectedCategory === $item['id']
                                        ? 'bg-gradient-to-r from-red-500 to-red-600 text-white shadow-lg'
                                        : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-white' }}">
                                {{ $item['name'] }}
                            </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <!-- Products Grid -->
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-lg p-6">
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-5 gap-4">
                        @php $lowStockThreshold = (int) env('POS_LOW_STOCK_THRESHOLD', \App\Models\Product::LOW_STOCK_THRESHOLD); @endphp
                        @foreach ($products as $item)
                        @php $isLowStock = $item->stock_quantity > 0 && $item->stock_quantity <= $lowStockThreshold; @endphp
                        <div wire:click="addToOrder({{ $item->id }})"
                            class="group bg-white dark:bg-gray-700 rounded-xl shadow-md hover:shadow-2xl transform hover:scale-105 transition-all duration-300 cursor-pointer overflow-hidden {{ $isLowStock ? 'ring-2 ring-amber-400 dark:ring-amber-500' : '' }}">
                            <div class="relative">
                                @php
                                $img = is_array($item->images) ? ($item->images[0] ?? null) : null;
                                @endphp
                                <img src="{{ $img ? \App\Support\MediaUrl::fromKey($img) : asset('assets/icons/ic-cube.png') }}" alt="{{ $item->name }}"
                                    class="w-full h-32 object-cover">
                                @if ($isLowStock)
                                <span class="absolute top-2 left-2 inline-flex items-center gap-1 rounded-md bg-amber-400 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-amber-900 shadow">
                                    ⚠ Hampir habis
                                </span>
                                @endif
                            </div>
                            <div class="p-4">
                                <h3 class="text-sm font-semibold text-gray-800 dark:text-white line-clamp-2 mb-3 min-h-[2.5rem]">
                                    {{ $item->name }}
                                </h3>
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1 space-y-1.5">
                                        <p class="text-lg font-bold text-red-600 dark:text-red-400 leading-tight whitespace-nowrap">
                                            <span class="text-base font-semibold opacity-90">Rp</span>
                                            <span class="ml-0.5 tabular-nums">{{ number_format($this->posDisplayUnitPrice($item), 0, ',', '.') }}</span>
                                        </p>
                                        @if ($member_id && $item->member_selling_price !== null)
                                        <span
                                            class="inline-flex w-fit items-center rounded-md bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-emerald-800 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-950/50 dark:text-emerald-300 dark:ring-emerald-500/30">
                                            Harga anggota
                                        </span>
                                        @endif
                                        @if ($item->relationLoaded('units') && $item->units->count() > 0)
                                        <div class="flex flex-wrap gap-1 pt-1">
                                            @foreach ($item->units as $unit)
                                            <button
                                                type="button"
                                                wire:click.stop="addToOrder({{ $item->id }}, {{ $unit->id }})"
                                                class="inline-flex items-center rounded-md bg-gray-100 px-2 py-0.5 text-[10px] font-medium text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-red-50 hover:text-red-700 dark:bg-gray-600 dark:text-gray-100 dark:ring-gray-500">
                                                {{ $unit->label }}
                                            </button>
                                            @endforeach
                                        </div>
                                        @endif
                                    </div>
                                    <span
                                        class="shrink-0 rounded-md px-2 py-1 text-xs font-medium tabular-nums
                                            {{ $isLowStock
                                                ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'
                                                : 'bg-gray-100 text-gray-600 dark:bg-gray-600 dark:text-gray-200' }}"
                                        title="Stok">
                                        {{ $item->stock_quantity }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        @endforeach
                    </div>

                    <!-- Pagination -->
                    <div class="mt-6 pt-6 border-t border-gray-200 dark:border-gray-700">
                        <x-filament::pagination :paginator="$products" :page-options="[5, 10, 20, 50, 100]"
                            current-page-option-property="perPage" />
                    </div>
                </div>
            </div>

            <!-- Cart Section -->
            <div class="xl:col-span-1">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-lg p-6 sticky top-6">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-xl font-bold text-gray-800 dark:text-white">Keranjang</h2>
                        <button wire:click="resetOrder"
                            class="px-4 py-2 bg-red-500 hover:bg-red-600 text-white text-sm font-medium rounded-lg transition-colors duration-200">
                            Reset
                        </button>
                    </div>

                    @php
                        $memberPickerOptions = collect($members)
                            ->map(function ($m) {
                                if (is_array($m)) {
                                    return [
                                        'id' => (int) ($m['id'] ?? 0),
                                        'label' => ($m['full_name'] ?? '').' — '.($m['member_number'] ?? ''),
                                    ];
                                }

                                return [
                                    'id' => (int) $m->id,
                                    'label' => $m->full_name.' — '.$m->member_number,
                                ];
                            })
                            ->values()
                            ->all();
                    @endphp
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 dark:text-white mb-2">
                            Pembeli / anggota
                        </label>
                        <div
                            class="relative"
                            x-data="{
                                open: false,
                                q: '',
                                members: {{ \Illuminate\Support\Js::from($memberPickerOptions) }},
                                memberId: @entangle('member_id').live,
                                filterMembers() {
                                    const s = this.q.trim().toLowerCase();
                                    if (! s) {
                                        return this.members;
                                    }
                                    return this.members.filter((m) => m.label.toLowerCase().includes(s));
                                },
                                displayLabel() {
                                    if (this.memberId === null || this.memberId === '' || this.memberId === undefined) {
                                        return 'Umum (harga reguler)';
                                    }
                                    const id = Number(this.memberId);
                                    const m = this.members.find((x) => Number(x.id) === id);
                                    return m ? m.label : 'Umum (harga reguler)';
                                },
                                pickMember(id) {
                                    this.memberId = id;
                                    this.open = false;
                                    this.q = '';
                                },
                            }"
                            @keydown.escape.window="if (open) { open = false }"
                            @click.outside="open = false"
                        >
                            <div
                                class="flex w-full overflow-hidden rounded-xl border border-gray-200 bg-white text-sm text-gray-900 transition focus-within:ring-2 focus-within:ring-red-500 focus-within:border-transparent dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                                <button
                                    type="button"
                                    @click="open = !open"
                                    class="min-w-0 flex-1 truncate px-4 py-3 text-left font-normal outline-none"
                                >
                                    <span x-text="displayLabel()"></span>
                                </button>
                                <div
                                    class="flex shrink-0 items-stretch divide-x divide-gray-200 dark:divide-gray-600">
                                    <button
                                        type="button"
                                        class="px-2.5 text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                                        x-show="memberId !== null && memberId !== ''"
                                        x-cloak
                                        @click.stop="pickMember(null)"
                                        aria-label="Kosongkan pilihan anggota"
                                    >
                                        <svg class="mx-auto h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                            aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        class="px-3 text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                                        @click.stop="open = !open"
                                        aria-label="Buka atau tutup daftar anggota"
                                    >
                                        <svg class="h-5 w-5 transition-transform duration-200" :class="{ 'rotate-180': open }"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            <div
                                x-show="open"
                                x-cloak
                                x-transition:enter="transition ease-out duration-100"
                                x-transition:enter-start="opacity-0 scale-95"
                                x-transition:enter-end="opacity-100 scale-100"
                                class="absolute z-[60] mt-1 flex max-h-64 w-full flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg dark:border-gray-600 dark:bg-gray-800"
                            >
                                <div class="border-b border-gray-100 p-2 dark:border-gray-700">
                                    <input
                                        type="search"
                                        x-model="q"
                                        @click.stop
                                        autocomplete="off"
                                        placeholder="Ketik untuk mencari..."
                                        class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-900 placeholder:text-gray-400 focus:border-red-500 focus:outline-none focus:ring-2 focus:ring-red-200 dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder:text-gray-500 dark:focus:ring-red-900/40"
                                    />
                                </div>
                                <ul class="max-h-52 overflow-y-auto py-1 text-sm">
                                    <li>
                                        <button
                                            type="button"
                                            @click="pickMember(null)"
                                            class="flex w-full px-4 py-2.5 text-left text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700/80"
                                            :class="{ 'bg-gray-100 dark:bg-gray-700': memberId === null || memberId === '' }"
                                        >
                                            Umum (harga reguler)
                                        </button>
                                    </li>
                                    <template x-for="m in filterMembers()" :key="m.id">
                                        <li>
                                            <button
                                                type="button"
                                                @click="pickMember(m.id)"
                                                class="flex w-full px-4 py-2.5 text-left text-gray-800 hover:bg-gray-100 dark:text-gray-100 dark:hover:bg-gray-700/80"
                                                :class="{ 'bg-gray-100 dark:bg-gray-700': Number(memberId) === Number(m.id) }"
                                                x-text="m.label"
                                            ></button>
                                        </li>
                                    </template>
                                </ul>
                                <p class="border-t border-gray-100 px-3 py-2 text-center text-xs text-gray-400 dark:border-gray-700 dark:text-gray-500"
                                    x-show="q.trim() !== '' && filterMembers().length === 0"
                                    x-cloak>
                                    Tidak ada anggota dengan kata kunci tersebut.
                                </p>
                            </div>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                            Pilih anggota untuk memakai <strong>harga jual khusus anggota</strong> (jika diisi di master produk).
                        </p>
                    </div>

                    @if (count($order_items) === 0)
                    <div class="flex flex-col items-center justify-center py-12">
                        <img src="{{ asset('assets/icons/ic-cart-empty.png') }}" alt="Empty Cart"
                            class="w-24 h-24 mb-4 opacity-50">
                        <p class="text-gray-500 dark:text-gray-400 font-medium">Keranjang Kosong</p>
                        <p class="text-sm text-gray-400 dark:text-gray-500 mt-1">Pilih produk untuk memulai</p>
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
                        x-data="posCartPricing(@js([
                            'discountOpen' => $shouldOpenDiscount,
                            'lines' => $cartLinesForAlpine,
                            'discountPercentInput' => $discount_percent_input,
                            'discountAmountInput' => $discount_amount_input,
                            'defaultImageUrl' => asset('assets/icons/ic-cube.png'),
                        ]))"
                        x-init="bootstrap($wire)"
                    >
                    <div
                        class="space-y-3"
                        :class="lines.length >= 4 ? 'max-h-[400px] overflow-y-auto pr-2' : ''"
                    >
                        <template x-for="(line, index) in lines" :key="line.lineKey">
                        <div
                            class="bg-gray-50 dark:bg-gray-700 rounded-xl p-3 transition-all duration-200 hover:shadow-md">
                            <div class="flex items-center gap-3">
                                <img x-bind:src="line.imageUrl"
                                    x-bind:alt="line.name"
                                    class="w-16 h-16 object-cover rounded-lg shadow-sm">
                                <div class="flex-1 min-w-0">
                                    <h4
                                        class="text-sm font-semibold text-gray-800 dark:text-white line-clamp-1"
                                        x-text="line.name">
                                    </h4>
                                    <p class="text-sm text-gray-600 dark:text-gray-400">
                                        Harga Rp <span x-text="formatDisplay(line.price)"></span>
                                    </p>
                                </div>
                            </div>
                            <div class="mt-2">
                                <label class="block text-xs text-gray-500 dark:text-gray-400 mb-1">Diskon / unit
                                    (Rp)</label>
                                <input type="text"
                                    inputmode="numeric"
                                    x-bind:value="line.discountInput"
                                    x-on:input="onLineDiscountInput(line, $event)"
                                    x-on:blur="syncLineDiscount($wire, index)"
                                    x-on:keydown.enter.prevent="syncLineDiscount($wire, index)"
                                    class="w-full px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm"
                                    placeholder="0">
                            </div>
                            <div class="flex items-center justify-between mt-3">
                                <span class="text-sm text-gray-500 dark:text-gray-400">
                                    Subtotal: Rp <span x-text="formatDisplay(lineSubtotal(line))"></span>
                                </span>
                                <div class="flex items-center gap-2">
                                    <button type="button"
                                        x-on:click="adjustLineQty($wire, index, -1)"
                                        class="w-8 h-8 rounded-lg bg-gray-200 dark:bg-gray-600 hover:bg-white dark:hover:bg-gray-500 text-gray-700 dark:text-white font-medium transition-colors duration-200">
                                        -
                                    </button>
                                    <input type="number"
                                        min="1"
                                        inputmode="numeric"
                                        x-bind:value="line.qty"
                                        x-on:input="onLineQtyInput(index, $event)"
                                        x-on:blur="syncLineQty($wire, index)"
                                        x-on:keydown.enter.prevent="syncLineQty($wire, index)"
                                        class="w-16 text-center rounded border border-gray-300 dark:bg-gray-800 dark:text-white text-sm">
                                    <button type="button"
                                        x-on:click="adjustLineQty($wire, index, 1)"
                                        class="w-8 h-8 rounded-lg bg-red-500 hover:bg-red-600 text-white font-medium transition-colors duration-200">
                                        +
                                    </button>
                                </div>
                            </div>
                        </div>
                        </template>
                    </div>

                    <!-- Diskon (toggle) & ringkasan total -->
                    <div
                        class="mt-6 pt-6 border-t-2 border-gray-200 dark:border-gray-700 space-y-4"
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
                                    <svg class="h-5 w-5 shrink-0 text-gray-400 transition-transform duration-200"
                                        :class="{ 'rotate-180': discountOpen }"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>

                                <button
                                    type="button"
                                    x-on:click="clearDiscount($wire)"
                                    class="shrink-0 text-xs font-medium text-red-600 hover:underline dark:text-red-400"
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

                    <!-- Checkout Button -->
                    <button type="button"
                        x-on:click="openCheckout($wire)"
                        x-bind:disabled="checkoutLoading"
                        class="w-full mt-4 py-4 bg-gradient-to-r from-red-500 to-red-600 hover:from-red-600 hover:to-red-700 text-white font-semibold rounded-xl shadow-lg hover:shadow-xl transform hover:scale-105 transition-all duration-200 disabled:opacity-70 disabled:cursor-not-allowed disabled:transform-none disabled:hover:shadow-lg">
                        <div class="flex items-center justify-center gap-2">
                            <svg x-show="!checkoutLoading" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z">
                                </path>
                            </svg>
                            <svg x-show="checkoutLoading" x-cloak class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span x-text="checkoutLoading ? 'Memproses...' : 'Checkout'"></span>
                        </div>
                    </button>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Checkout Modal -->
    @if ($showCheckoutModal)
    <div wire:ignore.self
        class="fixed inset-0 bg-black/60 backdrop-blur-sm flex justify-center items-center z-50 p-4">
        <div
            class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-2xl transform scale-95 animate-modal-appear">
            <div class="p-6">
                <form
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
                            if (this.payLoading) {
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
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="col-span-1">
                            <!-- Total Belanja Display -->
                            <div class="bg-gradient-to-r from-blue-500 to-blue-600 rounded-xl p-4 mb-6 text-white space-y-1">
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
                                <div class="text-sm opacity-90 pt-1 border-t border-white/30">Total bayar</div>
                                <div class="text-3xl font-bold">
                                    Rp {{ number_format($grand_total, 0, ',', '.') }}
                                </div>
                            </div>

                            <!-- Pembeli: satu sumber di panel Keranjang -->
                            <div class="mb-4 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-600 dark:bg-gray-900/40">
                                <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Pembeli
                                </p>
                                @if ($member_id)
                                    @php
                                        $checkoutMember = $members->firstWhere('id', (int) $member_id);
                                    @endphp
                                    <p class="mt-1 text-sm font-semibold text-gray-900 dark:text-white">
                                        {{ $checkoutMember?->full_name ?? 'Anggota' }}
                                        @if ($checkoutMember)
                                            <span class="font-normal text-gray-600 dark:text-gray-300">—
                                                {{ $checkoutMember->member_number }}</span>
                                        @endif
                                    </p>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Harga mengikuti pengaturan anggota.
                                        Ubah pembeli di panel <strong>Keranjang</strong>.</p>
                                @else
                                    <p class="mt-1 text-sm text-gray-800 dark:text-gray-200">Umum (non-anggota)</p>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Pilih anggota di dropdown
                                        <strong>Pembeli / anggota</strong> di atas keranjang bila perlu harga khusus.</p>
                                @endif
                                <button type="button" wire:click="$set('showCheckoutModal', false)"
                                    class="mt-3 text-xs font-medium text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300">
                                    ← Kembali ke keranjang untuk ubah pembeli
                                </button>
                                @error('member_id')
                                    <span class="mt-2 block text-red-500 text-sm">{{ $message }}</span>
                                @enderror
                            </div>

                            <!-- Customer Name -->
                            <div class="mb-4 {{ $member_id ? 'hidden' : '' }}">
                                <label class="block text-sm font-medium text-gray-700 dark:text-white mb-2">
                                    Nama Customer
                                </label>
                                <input type="text" wire:model="name"
                                    class="w-full px-4 py-3 rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 dark:text-white focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200"
                                    placeholder="Masukkan nama customer">
                            </div>

                            <!-- Payment Method -->
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 dark:text-white mb-2">
                                    Metode Pembayaran
                                </label>
                                <select wire:model.live="payment_method_id"
                                    class="w-full px-4 py-3 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200"
                                    required>
                                    <option value="">Pilih metode pembayaran</option>
                                    @foreach ($payment_methods as $method)
                                    <option value="{{ $method->id }}">{{ $method->name }}</option>
                                    @endforeach
                                </select>
                                @error('payment_method_id')
                                <span class="text-red-500 text-sm mt-1">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>
                        <div class="col-span-1">
                            <!-- Change Display -->
                            <div class="mb-6">
                                <div class="bg-gradient-to-r from-yellow-500 to-yellow-600 rounded-xl p-4 mb-6 text-white">
                                    <div class="text-sm opacity-90">Kembalian</div>
                                    <div class="text-3xl font-bold transition-all duration-300">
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
                                <label class="block text-sm font-medium text-gray-700 dark:text-white mb-2">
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
                                        x-on:keydown.enter.prevent="syncToLivewire()"
                                        class="w-full pl-12 pr-4 py-3 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:ring-2 focus:ring-red-500 focus:border-transparent transition-all duration-200 text-lg font-medium"
                                        placeholder="0" required autocomplete="off" inputmode="numeric">
                                    @error('cash_received')
                                    <span class="text-red-500 text-sm mt-1">{{ $message }}</span>
                                    @enderror
                                </div>

                                <!-- Quick Cash Buttons -->
                                <div class="grid grid-cols-3 gap-2 mt-3">
                                    @if ($grand_total > 0)
                                    <button type="button"
                                        x-on:click="setQuickAmount({{ (int) $grand_total }})"
                                        class="py-2 px-3 bg-emerald-100 dark:bg-emerald-900/40 rounded-lg text-sm font-semibold text-emerald-800 dark:text-emerald-200 transition-colors duration-200 col-span-3">
                                        Uang pas (Rp {{ number_format($grand_total, 0, ',', '.') }})
                                    </button>
                                    @endif
                                    @php
                                    $quickAmounts = [50000, 100000, 150000, 200000, 500000, 1000000];
                                    @endphp
                                    @foreach ($quickAmounts as $amount)
                                    <button type="button"
                                        x-on:click="setQuickAmount({{ $amount }})"
                                        class="py-2 px-3 bg-gray-100 dark:bg-gray-700 rounded-lg text-sm font-medium text-gray-700 dark:text-white transition-colors duration-200">
                                        {{ number_format($amount, 0, ',', '.') }}
                                    </button>
                                    @endforeach
                                </div>
                            </div>
                            @else
                            <!-- Non-Cash Payment Info -->
                            <div class="mb-6">
                                <div class=" rounded-xl p-4">
                                    <div class="flex items-center space-x-2">
                                        <svg class="w-8 h-8 text-amber-600 dark:text-amber-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                            </path>
                                        </svg>
                                        <span class="text-sm text-amber-700 dark:text-amber-500">
                                            Pembayaran non-tunai akan diproses sesuai nominal total belanja
                                        </span>
                                    </div>
                                </div>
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
                            class="flex-1 py-3 bg-gradient-to-r from-red-500 to-pink-600 hover:from-red-600 hover:to-pink-700 text-white font-medium rounded-xl transition-all duration-200 transform hover:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed">
                            Batal
                        </button>
                        <button type="submit"
                            @if ($is_cash)
                            x-bind:disabled="!canPay || payLoading"
                            @else
                            wire:loading.attr="disabled"
                            wire:target="checkout"
                            @endif
                            class="flex-1 py-3 bg-gradient-to-r from-green-500 to-emerald-600 hover:from-green-600 hover:to-emerald-700 text-white font-medium rounded-xl shadow-lg hover:shadow-xl transition-all duration-200 transform hover:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:scale-100">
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
    <div wire:ignore.self
        class="fixed inset-0 bg-black/60 backdrop-blur-sm flex justify-center items-center z-50 p-4">
        <div
            class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-md transform animate-modal-appear">
            <div class="p-6">
                <!-- Success Icon Animation -->
                <div class="mx-auto w-20 h-20 mb-4">
                    <svg class="w-full h-full text-red-500 animate-success-check" fill="none"
                        viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2"
                            class="animate-circle-draw" />
                        <path d="M7 12l3 3 7-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round" class="animate-check-draw" />
                    </svg>
                </div>

                <h3 class="text-2xl font-bold text-gray-800 dark:text-white mb-2 text-center">
                    Pembayaran Berhasil!
                </h3>

                <p class="text-gray-600 dark:text-white text-center mb-6">
                    Transaksi telah berhasil diproses
                </p>

                <!-- Transaction Summary -->
                <div class="bg-gray-50 dark:bg-gray-600 rounded-xl p-4 mb-6">
                    <div class="space-y-2 text-sm">
                        @if ($orderToPrint)
                        @php
                        $order = \App\Models\PosTransaction::find($orderToPrint);
                        @endphp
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
                        @if (($order->change_amount ?? 0) > 0)
                        <div class="flex justify-between">
                            <span class="text-gray-600 dark:text-gray-400">Kembalian</span>
                            <span class="font-medium text-red-600">Rp
                                {{ number_format($order->change_amount, 0, ',', '.') }}</span>
                        </div>
                        @endif
                        @endif
                        @endif
                    </div>
                </div>

                <!-- Print Options -->
                <div class="space-y-3">
                    <h4 class="text-sm font-medium text-gray-700 dark:text-white mb-2">
                        Cetak Struk?
                    </h4>

                    <div class="grid grid-cols-2 gap-3">
                        @if (!$print_via_bluetooth)
                        <button wire:click="printLocalKabel"
                            class="flex items-center justify-center space-x-2 py-3 bg-gradient-to-r from-emerald-500 to-green-600 hover:from-emerald-600 hover:to-green-700 text-white font-medium rounded-xl transition-all duration-200 transform hover:scale-[0.98]">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z">
                                </path>
                            </svg>
                            <span>Cetak Struk</span>
                        </button>
                        @else
                        <button wire:click="printBluetooth"
                            class="flex items-center justify-center space-x-2 py-3 bg-gradient-to-r from-emerald-500 to-green-600 hover:from-emerald-600 hover:to-green-700 text-white font-medium rounded-xl transition-all duration-200 transform hover:scale-[0.98]">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0">
                                </path>
                            </svg>
                            <span>Cetak Struk</span>
                        </button>
                        @endif

                        <button wire:click="$set('showConfirmationModal', false)"
                            class="flex items-center justify-center space-x-2 py-3 bg-gradient-to-r from-red-500 to-pink-600 hover:from-red-600 hover:to-pink-700 text-white font-medium rounded-xl transition-all duration-200 transform hover:scale-[0.98]">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                            <span>Lewati</span>
                        </button>
                    </div>
                </div>

                <!-- Auto-close countdown -->
                <div class="mt-4 text-center text-xs text-gray-500 dark:text-gray-400" x-data="paymentSuccessTimer()">
                    Modal akan tertutup dalam <span x-text="seconds"></span> detik
                </div>
            </div>
        </div>
    </div>

    <!-- Success Animation Styles -->
    <style>
        @keyframes circle-draw {
            to {
                stroke-dashoffset: 0;
            }
        }

        @keyframes check-draw {
            to {
                stroke-dashoffset: 0;
            }
        }

        .animate-circle-draw {
            stroke-dasharray: 62.83;
            stroke-dashoffset: 62.83;
            animation: circle-draw 0.6s ease-out forwards;
        }

        .animate-check-draw {
            stroke-dasharray: 24;
            stroke-dashoffset: 24;
            animation: check-draw 0.3s ease-out 0.6s forwards;
        }

        .animate-success-check {
            animation: scale-up 0.3s ease-out 0.9s forwards;
            transform: scale(0);
        }

        @keyframes scale-up {
            to {
                transform: scale(1);
            }
        }
    </style>
    @endif
</div>