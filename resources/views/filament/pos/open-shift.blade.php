{{-- Layar kasir sebelum shift dibuka: kasir mengisi modal awal di laci. --}}
<div class="app-pos-shift-gate">
    <form wire:submit="openShift" class="app-pos-shift-card"
        x-data="{
            amount: @js($opening_cash_input),
            format(event) {
                const raw = event.target.value.replace(/\D/g, '');
                this.amount = raw === '' ? '' : raw.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                event.target.value = this.amount;
                $wire.set('opening_cash_input', this.amount, false);
            },
        }">
        <div class="app-pos-shift-icon">
            <x-filament::icon icon="heroicon-o-lock-open" class="h-7 w-7" />
        </div>

        <div class="text-center">
            <h2 class="app-pos-shift-title">Buka shift kasir</h2>
            <p class="app-pos-shift-text">
                Hitung uang di laci kasir sebelum mulai melayani. Jumlah ini menjadi modal awal
                dan dicocokkan saat tutup kasir.
            </p>
        </div>

        <div class="w-full space-y-1.5">
            <label for="pos-opening-cash" class="app-pos-shift-label">Modal awal di laci</label>
            <x-filament::input.wrapper prefix="Rp" :valid="! $errors->has('opening_cash_input')">
                <input type="text" id="pos-opening-cash" inputmode="numeric" autocomplete="off" autofocus
                    x-bind:value="amount" x-on:input="format($event)" placeholder="0"
                    class="fi-input text-lg font-semibold">
            </x-filament::input.wrapper>
            @error('opening_cash_input')
                <p class="text-sm text-danger-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="w-full space-y-1.5">
            <label for="pos-opening-note" class="app-pos-shift-label">Catatan <span class="font-normal text-gray-500">(opsional)</span></label>
            <x-filament::input.wrapper :valid="! $errors->has('opening_note')">
                <input type="text" id="pos-opening-note" wire:model="opening_note" maxlength="500" autocomplete="off"
                    placeholder="Contoh: modal dari bendahara" class="fi-input">
            </x-filament::input.wrapper>
            @error('opening_note')
                <p class="text-sm text-danger-600">{{ $message }}</p>
            @enderror
        </div>

        <x-filament::button type="submit" size="xl" icon="heroicon-m-play" class="w-full"
            wire:loading.attr="disabled" wire:target="openShift">
            <span wire:loading.remove wire:target="openShift">Buka shift</span>
            <span wire:loading wire:target="openShift">Membuka shift…</span>
        </x-filament::button>
    </form>
</div>
