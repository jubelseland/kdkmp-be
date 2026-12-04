@php
    $sampleReceipt = [
        'store' => ['name' => 'TEST CETAK', 'address' => 'Struk percobaan', 'phone' => '-'],
        'name_kasir' => 'Admin',
        'date' => now()->format('d-m-Y H:i:s'),
        'order' => [
            'transaction_number' => 'TEST-0001',
            'payment_method' => ['name' => 'Tunai'],
            'subtotal' => 15000,
            'total_amount' => 15000,
            'cash_received' => 20000,
            'change_amount' => 5000,
        ],
        'items' => [
            ['product_name' => 'Contoh Barang', 'quantity' => 1, 'unit_price' => 15000],
        ],
    ];
@endphp

<div
    x-data="{
        deviceName: localStorage.getItem('pos-bluetooth-printer') ?? null,
        connected: false,
        busy: false,
        async init() {
            await this.load();
            this.connected = Boolean(window.connectedPrinter?.gatt?.connected);
            this.busy = true;
            await window.restorePrinter();
            this.busy = false;
            this.sync();
        },
        sync() {
            this.deviceName = localStorage.getItem('pos-bluetooth-printer') ?? null;
            this.connected = Boolean(window.connectedPrinter?.gatt?.connected);
        },
        async load() {
            if (typeof window.getPrinter === 'function') return;
            await new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = '{{ asset('js/printer-thermal.js') }}?v={{ filemtime(public_path('js/printer-thermal.js')) }}';
                script.onload = resolve;
                script.onerror = reject;
                document.head.appendChild(script);
            });
        },
        async connect() {
            this.busy = true;
            await this.load();
            window.connectedPrinter = (await window.getPrinter()) ?? window.connectedPrinter;
            this.busy = false;
            this.sync();
        },
        forget() {
            window.forgetPrinter();
            this.sync();
        },
        async test() {
            this.busy = true;
            await this.load();
            await window.printPosThermalReceipt(@js($sampleReceipt));
            this.busy = false;
            this.sync();
        },
    }"
    x-on:pos-printer.window="sync()"
>
<x-filament::section
    icon="heroicon-o-signal"
    heading="Printer Bluetooth"
    description="Sambungan Bluetooth hanya berlaku di browser perangkat ini dan diingat untuk lain waktu."
>
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="text-sm">
            <template x-if="deviceName">
                <p><span class="font-semibold" x-text="deviceName"></span> <span x-text="connected ? '(tersambung)' : '(belum tersambung, tekan Hubungkan Printer)'" class="text-gray-500 dark:text-gray-400"></span></p>
            </template>
            <template x-if="! deviceName">
                <p class="text-gray-500 dark:text-gray-400">Belum ada printer yang dihubungkan di perangkat ini.</p>
            </template>
        </div>

        <div class="flex flex-wrap gap-2">
            <x-filament::button type="button" icon="heroicon-o-link" x-on:click="connect()" x-bind:disabled="busy">
                Hubungkan Printer
            </x-filament::button>
            <x-filament::button type="button" color="gray" icon="heroicon-o-printer" x-on:click="test()" x-bind:disabled="busy">
                Test Cetak Bluetooth
            </x-filament::button>
            <x-filament::button type="button" color="gray" x-show="deviceName" x-on:click="forget()">
                Lupakan
            </x-filament::button>
        </div>
    </div>
</x-filament::section>
</div>
