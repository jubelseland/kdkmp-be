<div class="space-y-4" wire:ignore>
    <p class="text-sm text-gray-600 dark:text-gray-400">
        Pastikan printer thermal sudah dipasangkan (Chrome atau Edge, situs HTTPS atau localhost). Klik tombol di bawah untuk mengirim ke printer Bluetooth.
    </p>
    <div
        x-data="{
            loading: false,
            payload: {{ \Illuminate\Support\Js::from($payload) }},
            {{-- Struk transaksi memakai printPosThermalReceipt; rekap tutup kasir memakai printPosThermalReport. --}}
            printFunction: {{ \Illuminate\Support\Js::from($printFunction ?? 'printPosThermalReceipt') }},
            async printReceipt() {
                this.loading = true;
                try {
                    if (typeof window[this.printFunction] !== 'function') {
                        await new Promise((resolve, reject) => {
                            const s = document.createElement('script');
                            s.src = {{ \Illuminate\Support\Js::from(asset('js/printer-thermal.js').'?v='.filemtime(public_path('js/printer-thermal.js'))) }};
                            s.onload = resolve;
                            s.onerror = () => reject(new Error('Gagal memuat skrip printer'));
                            document.head.appendChild(s);
                        });
                    }
                    await window[this.printFunction](this.payload);
                } catch (e) {
                    console.error(e);
                    if (window.FilamentNotification) {
                        new window.FilamentNotification()
                            .title('Gagal mencetak')
                            .body(e.message || String(e))
                            .danger()
                            .send();
                    }
                } finally {
                    this.loading = false;
                }
            },
        }"
    >
        <x-filament::button type="button" color="success" x-bind:disabled="loading" x-on:click="printReceipt()">
            <span x-show="!loading">{{ $buttonLabel ?? 'Cetak ke Bluetooth' }}</span>
            <span x-show="loading" x-cloak>Menyiapkan…</span>
        </x-filament::button>
    </div>
</div>
