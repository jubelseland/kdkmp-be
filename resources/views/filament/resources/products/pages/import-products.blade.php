<x-filament-panels::page>
    @php
        $stores = $this->officialStores();
        $statusLabels = ['new' => 'Baru', 'skipped' => 'Dilewati', 'error' => 'Bermasalah'];
        $statusColors = ['new' => 'success', 'skipped' => 'gray', 'error' => 'danger'];
    @endphp

    <x-filament::section heading="1. Pilih toko dan berkas">
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label class="fi-fo-field-wrp-label text-sm font-medium" for="storeId">Toko resmi tujuan</label>
                <x-filament::input.wrapper class="mt-1">
                    <x-filament::input.select id="storeId" wire:model="storeId">
                        <option value="">Pilih toko…</option>
                        @foreach ($stores as $store)
                            <option value="{{ $store->id }}">{{ $store->name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                @error('storeId') <p class="mt-1 text-sm text-danger-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="fi-fo-field-wrp-label text-sm font-medium" for="file">Berkas Excel (.xlsx, maks. 5 MB)</label>
                <input id="file" type="file" wire:model="file" accept=".xlsx,.xls" class="mt-1 block w-full text-sm" />
                @error('file') <p class="mt-1 text-sm text-danger-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <p class="mt-3 text-sm text-gray-500">
            Belum punya berkas? Klik <strong>Unduh Templat</strong> di kanan atas. Produk yang barcode atau SKU-nya sudah ada dilewati, tidak ditimpa.
        </p>

        <div class="mt-4">
            <x-filament::button wire:click="check" wire:loading.attr="disabled" wire:target="check,file">
                Periksa Berkas
            </x-filament::button>
        </div>
    </x-filament::section>

    @if ($summary)
        <x-filament::section heading="2. Pratinjau (belum ada yang tersimpan)">
            <div class="grid gap-3 sm:grid-cols-4">
                <div><div class="text-sm text-gray-500">Produk baru</div><div class="text-2xl font-semibold text-success-600">{{ $summary['new'] }}</div></div>
                <div><div class="text-sm text-gray-500">Dilewati (sudah ada)</div><div class="text-2xl font-semibold">{{ $summary['skipped'] }}</div></div>
                <div><div class="text-sm text-gray-500">Bermasalah</div><div class="text-2xl font-semibold text-danger-600">{{ $summary['error'] }}</div></div>
                <div><div class="text-sm text-gray-500">Nilai stok awal</div><div class="text-2xl font-semibold">Rp{{ number_format($summary['stock_value'], 0, ',', '.') }}</div></div>
            </div>

            @if ($summary['new_categories'])
                <p class="mt-3 text-sm text-gray-500">Kategori baru yang akan dibuat: {{ implode(', ', $summary['new_categories']) }}.</p>
            @endif
            <p class="mt-1 text-sm text-gray-500">
                Stok awal membentuk persediaan berharga beli dan tidak dijurnal sebagai pembelian. Nilainya dicatat bendahara lewat saldo awal pembukuan.
            </p>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b">
                            <th class="py-2 pr-3">Baris</th><th class="pr-3">Status</th><th class="pr-3">Barcode</th><th class="pr-3">Nama</th>
                            <th class="pr-3 text-right">Harga beli</th><th class="pr-3 text-right">Harga jual</th><th class="pr-3 text-right">Stok</th><th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($previewRows as $row)
                            <tr class="border-b" wire:key="row-{{ $row['line'] }}">
                                <td class="py-2 pr-3">{{ $row['line'] }}</td>
                                <td class="pr-3"><x-filament::badge :color="$statusColors[$row['status']]">{{ $statusLabels[$row['status']] }}</x-filament::badge></td>
                                <td class="pr-3">{{ $row['barcode'] }}</td>
                                <td class="pr-3">{{ $row['name'] }}</td>
                                <td class="pr-3 text-right">{{ $row['purchase_price'] !== null ? number_format($row['purchase_price'], 0, ',', '.') : '-' }}</td>
                                <td class="pr-3 text-right">{{ $row['selling_price'] !== null ? number_format($row['selling_price'], 0, ',', '.') : '-' }}</td>
                                <td class="pr-3 text-right">{{ $row['stock'] }}</td>
                                <td>{{ implode('; ', $row['reasons']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if (($summary['hidden_new'] ?? 0) > 0)
                <p class="mt-2 text-sm text-gray-500">{{ $summary['hidden_new'] }} produk baru lainnya tidak ditampilkan di pratinjau, tetapi ikut disimpan.</p>
            @endif

            <div class="mt-4 flex items-center gap-3">
                <x-filament::button color="success" wire:click="import" wire:loading.attr="disabled" wire:target="import" :disabled="$summary['new'] === 0">
                    Simpan {{ $summary['new'] }} produk baru
                </x-filament::button>
                @if ($summary['error'] > 0)
                    <span class="text-sm text-gray-500">Baris bermasalah tidak ikut disimpan. Perbaiki di Excel lalu periksa lagi bila perlu.</span>
                @endif
            </div>
        </x-filament::section>
    @endif

    @if ($result)
        <x-filament::section heading="Hasil impor">
            <p class="text-sm">
                {{ $result['created'] }} produk ditambahkan, {{ $result['skipped'] }} dilewati.
                Nilai stok awal Rp{{ number_format($result['stock_value'], 0, ',', '.') }}.
            </p>
        </x-filament::section>
    @endif
</x-filament-panels::page>
