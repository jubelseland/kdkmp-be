{{-- Bar atas halaman kasir. id full-screen dan connect-button dipakai skrip layar penuh dan printer. --}}
@php
    $tenant = filament()->getTenant();
@endphp

<div class="app-pos-bar">
    {{-- Sama seperti panel: badge integrasi hanya tampil di panel admin (KDKMP). --}}
    @if (filament()->getCurrentPanel()?->getId() === 'admin')
        <div class="app-pos-integration">
            @include('filament.topbar.simkopdes-integration')
        </div>
    @endif

    <div class="app-pos-bar-title">
        <h1>POS Kasir</h1>
        @if ($tenant)
            <p>{{ $tenant->name }}</p>
        @endif
    </div>

    <div class="app-pos-clock" wire:ignore
        x-data="{
            now: new Date(),
            timer: null,
            init() { this.timer = setInterval(() => (this.now = new Date()), 1000); },
            destroy() { clearInterval(this.timer); },
        }">
        <time x-text="now.toLocaleTimeString('en-GB')">--:--:--</time>
        <span x-text="now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })"></span>
    </div>

    <div class="app-pos-printer-status" wire:ignore x-data="{ connected: Boolean(window.connectedPrinter) }"
        x-on:pos-printer.window="connected = $event.detail.connected">
        <span class="app-pos-dot" x-bind:class="{ 'app-pos-dot-on': connected }"></span>
        <span x-text="connected ? 'Printer Online' : 'Printer Offline'">Printer Offline</span>
    </div>

    <div class="app-pos-printer-status" wire:ignore
        x-data="{ online: navigator.onLine, products: window.PosOffline?.state.products ?? 0, syncing: false, pending: window.PosOffline?.state.pending ?? 0, failed: window.PosOffline?.state.failed ?? 0, sending: false, authError: false }"
        x-on:pos-offline.window="online = $event.detail.online; products = $event.detail.products; syncing = $event.detail.syncing; pending = $event.detail.pending; failed = $event.detail.failed; sending = $event.detail.sending; authError = $event.detail.authError"
        x-on:click="products > 0 && window.dispatchEvent(new CustomEvent('pos-offline-open'))"
        x-bind:style="products > 0 ? 'cursor: pointer' : ''"
        x-bind:title="products > 0 ? 'Klik untuk membuka kasir offline (' + products + ' produk tersimpan)' : 'Katalog offline belum diunduh'">
        <span class="app-pos-dot" x-bind:class="{ 'app-pos-dot-on': online }"></span>
        <span x-text="online ? (syncing ? 'Menyinkronkan…' : (sending ? 'Mengirim transaksi…' : 'Online')) : 'Offline'">Online</span>
        <span x-show="pending > 0" x-text="'· ' + pending + ' antre'"></span>
        <span x-show="failed > 0" class="text-danger-600" x-text="'· ' + failed + ' gagal'"></span>
        <span x-show="authError" class="text-danger-600">· sesi berakhir, masuk lagi</span>
    </div>

    <button type="button" id="connect-button" class="app-pos-bar-btn" title="Sambungkan printer Bluetooth">
        <x-filament::icon icon="heroicon-m-printer" class="h-5 w-5" />
        <span>Printer</span>
    </button>

    <button type="button" id="full-screen" class="app-pos-bar-btn" title="Layar penuh" aria-label="Layar penuh">
        <x-filament::icon icon="heroicon-m-arrows-pointing-out" class="h-5 w-5" />
    </button>

    <x-filament::button tag="a" :href="$route" color="warning" icon="heroicon-m-arrow-uturn-left">
        Kembali
    </x-filament::button>

    <div class="app-pos-user">
        <span>{{ filament()->getUserName(filament()->auth()->user()) }}</span>
        {{-- Posisi topbar: hanya avatar yang tampil dan menu terbuka ke bawah. --}}
        <x-filament-panels::user-menu :position="\Filament\Enums\UserMenuPosition::Topbar" />
    </div>
</div>
