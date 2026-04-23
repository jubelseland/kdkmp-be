<div class="space-y-4" wire:ignore>
    <p class="text-sm text-gray-600 dark:text-gray-400">
        Pastikan printer thermal sudah dipasangkan (Chrome atau Edge, situs HTTPS atau localhost). Klik tombol di bawah untuk mengirim struk ke printer Bluetooth.
    </p>
    <div
        x-data="{
            loading: false,
            payload: {{ \Illuminate\Support\Js::from($payload) }},
            async printReceipt() {
                this.loading = true;
                try {
                    if (typeof window.printPosThermalReceipt !== 'function') {
                        await new Promise((resolve, reject) => {
                            const s = document.createElement('script');
                            s.src = {{ \Illuminate\Support\Js::from(asset('js/printer-thermal.js')) }};
                            s.onload = resolve;
                            s.onerror = () => reject(new Error('Gagal memuat skrip printer'));
                            document.head.appendChild(s);
                        });
                    }
                    await window.printPosThermalReceipt(this.payload);
                } catch (e) {
                    console.error(e);
                    alert('Gagal mencetak: ' + (e.message || String(e)));
                } finally {
                    this.loading = false;
                }
            },
        }"
    >
        <x-filament::button type="button" color="success" x-bind:disabled="loading" x-on:click="printReceipt()">
            <span x-show="!loading">Cetak ke Bluetooth</span>
            <span x-show="loading" x-cloak>Menyiapkan…</span>
        </x-filament::button>
    </div>
</div>
