{{-- Bar atas halaman kasir. id full-screen dan connect-button dipakai skrip layar penuh dan printer. --}}
@php
    $tenant = filament()->getTenant();
@endphp

<div class="app-pos-bar">
    {{-- Sama seperti panel: badge integrasi hanya tampil di panel admin (KDKMP). --}}
    @if (\App\Support\Brand::showsSimkopdesBadge() && filament()->getCurrentPanel()?->getId() === 'admin')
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

    {{-- Status internet: saat normal cukup ikon hijau; teks lengkap hanya muncul bila ada yang perlu diperhatikan. --}}
    <div class="app-pos-printer-status" wire:ignore
        x-data="{ online: navigator.onLine, products: window.PosOffline?.state.products ?? 0, syncing: false, pending: window.PosOffline?.state.pending ?? 0, failed: window.PosOffline?.state.failed ?? 0, sending: false, authError: false,
            get needsAttention() { return ! this.online || this.syncing || this.sending || this.pending > 0 || this.failed > 0 || this.authError; } }"
        x-on:pos-offline.window="online = $event.detail.online; products = $event.detail.products; syncing = $event.detail.syncing; pending = $event.detail.pending; failed = $event.detail.failed; sending = $event.detail.sending; authError = $event.detail.authError"
        x-on:click="products > 0 && window.dispatchEvent(new CustomEvent('pos-offline-open'))"
        x-bind:class="{ 'app-pos-status-warn': ! online }"
        x-bind:style="products > 0 ? 'cursor: pointer' : ''"
        x-bind:title="! online ? 'Tidak ada internet' : (needsAttention ? 'Sinkronisasi transaksi offline' : 'Terhubung ke internet')
            + (products > 0 ? ' · klik untuk membuka kasir offline (' + products + ' produk tersimpan)' : ' · katalog offline belum diunduh')">
        <span x-show="online" class="app-pos-status-icon app-pos-status-ok"><x-filament::icon icon="heroicon-m-signal" class="h-5 w-5" /></span>
        <span x-show="! online" x-cloak class="app-pos-status-icon"><x-filament::icon icon="heroicon-m-signal-slash" class="h-5 w-5" /></span>
        <span x-show="needsAttention" x-cloak
            x-text="! online ? 'Offline' : (syncing ? 'Menyinkronkan…' : (sending ? 'Mengirim transaksi…' : 'Internet'))"></span>
        <span x-show="pending > 0" x-cloak x-text="'· ' + pending + ' antre'"></span>
        <span x-show="failed > 0" x-cloak class="text-danger-600" x-text="'· ' + failed + ' gagal'"></span>
        <span x-show="authError" x-cloak class="text-danger-600">· sesi berakhir, masuk lagi</span>
    </div>

    {{-- Status printer sekaligus tombol sambung: saat tersambung cukup ikon hijau, saat putus tampil "Printer terputus". --}}
    <button type="button" id="connect-button" class="app-pos-bar-btn" wire:ignore
        x-data="{ connected: Boolean(window.connectedPrinter) }"
        x-on:pos-printer.window="connected = $event.detail.connected"
        x-bind:class="{ 'app-pos-status-warn': ! connected }"
        x-bind:title="connected ? 'Printer siap · klik untuk mengganti printer' : 'Printer terputus · klik untuk menyambungkan'"
        x-bind:aria-label="connected ? 'Printer siap' : 'Printer terputus, klik untuk menyambungkan'">
        <span class="app-pos-status-icon" x-bind:class="{ 'app-pos-status-ok': connected }">
            <x-filament::icon icon="heroicon-m-printer" class="h-5 w-5" />
        </span>
        <span x-show="! connected" x-cloak>Printer terputus</span>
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
