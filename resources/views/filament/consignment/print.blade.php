{{-- Cetak nota, bukti, dan label titipan ke printer Bluetooth. $reports: dokumen teks; $labels: label barang. --}}
<div
    class="space-y-4"
    wire:ignore
    x-data="{
        busy: false,
        labels: {{ \Illuminate\Support\Js::from($labels ?? []) }},
        async print(name, payload) {
            this.busy = true;
            try {
                if (typeof window[name] !== 'function') {
                    await new Promise((resolve, reject) => {
                        const script = document.createElement('script');
                        script.src = {{ \Illuminate\Support\Js::from(asset('js/printer-thermal.js').'?v='.filemtime(public_path('js/printer-thermal.js'))) }};
                        script.onload = resolve;
                        script.onerror = () => reject(new Error('Skrip printer gagal dimuat. Muat ulang halaman ini.'));
                        document.head.appendChild(script);
                    });
                }
                await window[name](payload);
            } catch (e) {
                new window.FilamentNotification().title('Gagal mencetak').body(e.message || String(e)).danger().send();
            } finally {
                this.busy = false;
            }
        },
    }"
>
    <p class="text-sm text-gray-600 dark:text-gray-400">
        Nyalakan printer Bluetooth, lalu tekan tombol cetak. Gunakan Chrome atau Edge.
    </p>

    @foreach ($reports ?? [] as $label => $report)
        <x-filament::button type="button" icon="heroicon-o-printer" x-bind:disabled="busy" x-on:click="print('printPosThermalReport', {{ \Illuminate\Support\Js::from($report) }})">
            {{ $label }}
        </x-filament::button>
    @endforeach

    @if (($labels ?? []) !== [])
        <div class="space-y-3 border-t border-gray-200 pt-4 dark:border-white/10">
            <template x-for="(label, index) in labels" :key="index">
                <div class="flex items-center justify-between gap-3 text-sm">
                    <span>
                        <span class="font-medium" x-text="label.name"></span>
                        <span class="block text-gray-500 dark:text-gray-400" x-text="label.code + ' · ' + label.price"></span>
                    </span>
                    <label class="flex items-center gap-2">
                        <x-filament::input.wrapper class="w-24">
                            <x-filament::input type="number" min="0" max="200" x-model.number="label.copies" aria-label="Jumlah label" />
                        </x-filament::input.wrapper>
                        lembar
                    </label>
                </div>
            </template>
            <x-filament::button type="button" color="gray" icon="heroicon-o-qr-code" x-bind:disabled="busy" x-on:click="print('printPosThermalLabels', labels)">
                Cetak label barang
            </x-filament::button>
        </div>
    @endif
</div>
