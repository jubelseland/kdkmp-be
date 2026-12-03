{{-- Layar kasir offline. Logikanya di public/js/pos-offline-screen.js; Livewire tidak dipakai di sini. --}}
<script src="{{ asset('js/pos-offline-math.js') }}?v={{ filemtime(public_path('js/pos-offline-math.js')) }}"></script>
<script src="{{ asset('js/pos-offline-screen.js') }}?v={{ filemtime(public_path('js/pos-offline-screen.js')) }}"></script>

<div wire:ignore x-data="posOfflineScreen()" x-cloak x-show="open" x-transition.opacity
    class="fixed inset-0 z-[70] flex flex-col bg-gray-50 text-gray-950 dark:bg-gray-950 dark:text-white">
    <header class="flex flex-wrap items-center gap-3 border-b border-gray-200 bg-white px-4 py-3 dark:border-white/10 dark:bg-gray-900">
        <h2 class="text-lg font-semibold">Kasir Offline</h2>
        <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-800 dark:bg-amber-500/20 dark:text-amber-300">
            <span x-show="! online">Tidak ada koneksi.</span>
            <span x-show="online">Koneksi kembali.</span>
            Transaksi disimpan di perangkat ini.
        </span>
        <button type="button" class="text-sm text-gray-600 underline dark:text-gray-300"
            x-show="pending.length > 0 || failed.length > 0" x-on:click="showQueue = ! showQueue">
            <span x-text="pending.length + ' menunggu dikirim'"></span>
            <span class="text-danger-600" x-show="failed.length > 0" x-text="'· ' + failed.length + ' gagal'"></span>
        </button>

        <div class="ms-auto">
            <x-filament::button color="gray" icon="heroicon-m-arrow-uturn-left" x-show="online" x-on:click="close()">
                Kembali ke kasir online
            </x-filament::button>
        </div>
    </header>

    {{-- Antrean: gagal ditampilkan otomatis agar kasir tidak melewatkannya. --}}
    <section x-show="showQueue || failed.length > 0" x-cloak
        class="max-h-48 space-y-2 overflow-y-auto border-b border-gray-200 bg-white px-4 py-3 text-sm dark:border-white/10 dark:bg-gray-900">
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

    <div class="grid min-h-0 flex-1 gap-4 p-4 lg:grid-cols-[minmax(0,1fr)_26rem]">
        {{-- Produk --}}
        <section class="flex min-h-0 flex-col gap-3">
            <input type="search" x-ref="search" x-model="search" x-on:keydown.enter.prevent="submitSearch()"
                placeholder="Cari nama, SKU, atau pindai barcode"
                class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm dark:border-white/10 dark:bg-gray-900" />

            <div class="flex flex-wrap gap-2">
                <button type="button" x-on:click="categoryId = null"
                    class="rounded-full border px-3 py-1 text-sm"
                    x-bind:class="categoryId === null ? 'border-primary-600 bg-primary-600 text-white' : 'border-gray-300 bg-white dark:border-white/10 dark:bg-gray-900'">
                    Semua
                </button>
                <template x-for="category in catalog?.categories ?? []" :key="category.id">
                    <button type="button" x-on:click="categoryId = category.id"
                        class="rounded-full border px-3 py-1 text-sm"
                        x-bind:class="categoryId === category.id ? 'border-primary-600 bg-primary-600 text-white' : 'border-gray-300 bg-white dark:border-white/10 dark:bg-gray-900'">
                        <span x-text="category.name"></span>
                    </button>
                </template>
            </div>

            <div class="grid min-h-0 flex-1 content-start gap-3 overflow-y-auto sm:grid-cols-2 xl:grid-cols-3">
                <template x-for="product in products" :key="product.id">
                    <button type="button" x-on:click="add(product)"
                        class="flex flex-col gap-1 rounded-xl border border-gray-200 bg-white p-3 text-start shadow-sm transition hover:border-primary-500 dark:border-white/10 dark:bg-gray-900">
                        <span class="line-clamp-2 text-sm font-medium" x-text="product.name"></span>
                        <span class="text-sm font-semibold" x-text="money(defaultUnit(product).selling_price)"></span>
                        <span class="text-xs"
                            x-bind:class="stockLeft(product) <= 0 ? 'text-danger-600' : 'text-gray-500 dark:text-gray-400'"
                            x-text="'Stok ' + stockLeft(product) + ' ' + (product.unit ?? '')"></span>
                    </button>
                </template>
                <p x-show="products.length === 0" class="col-span-full py-10 text-center text-sm text-gray-500">
                    Produk tidak ditemukan.
                </p>
            </div>
        </section>

        {{-- Keranjang --}}
        <aside class="flex min-h-0 flex-col rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900">
            <div class="min-h-0 flex-1 divide-y divide-gray-100 overflow-y-auto dark:divide-white/10">
                <template x-for="line in cart" :key="line.product.id + '-' + (line.unit.id ?? 'x') + '-' + line.unit.label">
                    <div class="flex items-start gap-3 p-3">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium" x-text="line.product.name"></p>
                            <p class="text-xs text-gray-500 dark:text-gray-400"
                                x-text="money(price(line)) + ' / ' + line.unit.label"></p>
                            <p class="text-xs text-amber-600" x-show="stockLeft(line.product) < 0">
                                Stok tercatat kurang, tetap bisa dijual
                            </p>
                        </div>
                        <input type="number" min="1" x-bind:value="line.quantity"
                            x-on:change="setQuantity(line, $event.target.value); $event.target.value = line.quantity"
                            class="w-16 rounded-lg border border-gray-300 px-2 py-1 text-center text-sm dark:border-white/10 dark:bg-gray-950" />
                        <div class="w-24 text-end text-sm font-semibold" x-text="money(lineTotal(line))"></div>
                        <button type="button" x-on:click="remove(line)" aria-label="Hapus"
                            class="text-gray-400 hover:text-danger-600">
                            <x-filament::icon icon="heroicon-m-x-mark" class="h-5 w-5" />
                        </button>
                    </div>
                </template>
                <p x-show="cart.length === 0" class="p-6 text-center text-sm text-gray-500">Keranjang kosong</p>
            </div>

            <div class="space-y-3 border-t border-gray-200 p-3 text-sm dark:border-white/10">
                <div class="grid grid-cols-2 gap-2">
                    <input type="text" inputmode="decimal" x-model="percent" placeholder="Diskon %"
                        class="rounded-lg border border-gray-300 px-3 py-2 dark:border-white/10 dark:bg-gray-950" />
                    <input type="text" inputmode="numeric" x-model="amount" x-on:input="formatInput('amount')" placeholder="Diskon Rp"
                        class="rounded-lg border border-gray-300 px-3 py-2 dark:border-white/10 dark:bg-gray-950" />
                </div>

                <div class="flex justify-between"><span>Subtotal</span><span x-text="money(totals.subtotal)"></span></div>
                <div class="flex justify-between text-gray-500" x-show="totals.discountAmount > 0">
                    <span>Diskon</span><span x-text="'-' + money(totals.discountAmount)"></span>
                </div>
                <div class="flex justify-between text-lg font-semibold">
                    <span>Total</span><span x-text="money(totals.grandTotal)"></span>
                </div>

                <input type="text" inputmode="numeric" x-model="cash" x-on:input="formatInput('cash')" placeholder="Nominal bayar (tunai)"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/10 dark:bg-gray-950" />
                <div class="flex flex-wrap gap-2">
                    <template x-for="value in quickCash" :key="value">
                        <button type="button" x-on:click="cash = value.toLocaleString('id-ID')"
                            class="rounded-lg border border-gray-300 px-2 py-1 text-xs dark:border-white/10"
                            x-text="value === totals.grandTotal ? 'Uang pas' : money(value)"></button>
                    </template>
                </div>
                <div class="flex justify-between">
                    <span>Kembalian</span><span class="font-semibold" x-text="money(change)"></span>
                </div>

                <p class="text-sm text-danger-600" x-show="error" x-text="error"></p>

                <x-filament::button class="w-full" size="lg" icon="heroicon-m-banknotes" x-on:click="pay()">
                    Bayar Tunai
                </x-filament::button>
            </div>
        </aside>
    </div>

    {{-- Transaksi tersimpan --}}
    <div x-show="done" x-cloak class="absolute inset-0 z-10 flex items-center justify-center bg-black/50 p-4">
        <div class="w-full max-w-sm space-y-4 rounded-2xl bg-white p-6 text-center dark:bg-gray-900">
            <x-filament::icon icon="heroicon-o-check-circle" class="mx-auto h-12 w-12 text-success-600" />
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
                <x-filament::button icon="heroicon-m-printer" color="gray" x-on:click="printReceipt()">
                    Cetak struk
                </x-filament::button>
                <x-filament::button x-on:click="newSale()">Transaksi baru</x-filament::button>
            </div>
        </div>
    </div>
</div>
