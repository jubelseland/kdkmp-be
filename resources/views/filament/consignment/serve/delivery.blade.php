@php
    use App\Support\ConsignmentQuantity;
@endphp

<li class="space-y-4 py-5">
    @include('filament.consignment.serve.heading', ['number' => 1, 'title' => 'Penitipan barang'])

    <div class="space-y-4 sm:ps-11">
        @if (! $this->record->is_active)
            <p class="text-gray-600 dark:text-gray-400">Penitip ini nonaktif, sehingga tidak dapat menitipkan barang.</p>
        @elseif ($canCount)
            @if ($hasDueGoods && $goods->isNotEmpty())
                <p class="text-warning-700 dark:text-warning-400">Hitung sisa barang (langkah 2) terlebih dahulu agar barang lama dan baru tidak tercampur.</p>
            @endif

            @if ($this->isPrefilled)
                <p class="text-gray-600 dark:text-gray-400">Jumlah diisi sesuai penitipan terakhir. Kosongkan barang yang tidak dititipkan.</p>
            @endif

            @foreach ($goods as $product)
                <div wire:key="titip-{{ $product->id }}" class="flex flex-wrap items-start gap-x-6 gap-y-3">
                    <p class="basis-full font-semibold xl:flex-1 xl:basis-0 xl:pt-8">{{ $product->name }}</p>
                    <label class="space-y-1">
                        <span class="block text-sm text-gray-600 dark:text-gray-400">Jumlah</span>
                        <x-filament::input.wrapper class="w-44" :suffix="ConsignmentQuantity::unitLabel($product)" :valid="! $errors->has('deliveries.'.$product->id)">
                            <x-filament::input type="text" :inputmode="$product->is_weighed ? 'decimal' : 'numeric'" autocomplete="off" id="deliveries.{{ $product->id }}" wire:model="deliveries.{{ $product->id }}" />
                        </x-filament::input.wrapper>
                    </label>
                    @if ($product->consignment_category->requiresExpiryDate())
                        <label class="w-56 space-y-1">
                            <span class="block text-sm text-gray-600 dark:text-gray-400">Tanggal kedaluwarsa</span>
                            <x-filament::input.wrapper :valid="! $errors->has('expiryDates.'.$product->id)">
                                <x-filament::input type="date" min="{{ today()->toDateString() }}" id="expiryDates.{{ $product->id }}" wire:model="expiryDates.{{ $product->id }}" />
                            </x-filament::input.wrapper>
                            {{-- Urutan tanggal dan bulan di isian mengikuti bahasa perambannya, jadi tanggalnya ditulis juga dengan kata. --}}
                            <span
                                class="block text-sm text-gray-600 dark:text-gray-400"
                                x-data
                                x-text="$wire.expiryDates[{{ $product->id }}] ? new Date($wire.expiryDates[{{ $product->id }}] + 'T00:00').toLocaleDateString('id-ID', { dateStyle: 'long' }) : ''"
                            ></span>
                        </label>
                    @else
                        {{-- Kerajinan tidak bisa basi; tempatnya dikosongkan supaya kolom jumlah tetap lurus. --}}
                        <span class="hidden w-56 xl:block"></span>
                    @endif
                    {{-- Di HP, pesan di dekat tombol bisa berada di luar layar. --}}
                    @if ($failure = $errors->first('deliveries.'.$product->id) ?: $errors->first('expiryDates.'.$product->id))
                        <p class="w-full font-medium text-danger-600 sm:hidden dark:text-danger-400">{{ $failure }}</p>
                    @endif
                </div>
            @endforeach

            @if ($goods->isEmpty())
                <p class="text-gray-600 dark:text-gray-400">Belum ada barang yang terdaftar.</p>
            @endif
        @else
            <p class="text-gray-600 dark:text-gray-400">Penerimaan barang dilakukan oleh petugas toko.</p>
        @endif

        @include('filament.consignment.serve.message', [
            'fields' => ['deliveries.*', 'expiryDates.*', 'delivery'],
            'success' => $isDeliveryMessageShown ? 'Penitipan tersimpan pukul '.$receipt->received_at->format('H.i').'. Nota siap dicetak.' : null,
            'dismiss' => "dismissMessage('delivery', {$receipt?->id})",
        ])

        @php
            $isReceiving = $canCount && $this->record->is_active;
        @endphp
        @if ($receipt || $isReceiving)
            <div class="flex flex-wrap items-center gap-3">
                @if ($isReceiving && $this->registerGoodsAction->isVisible())
                    {{ $this->registerGoodsAction }}
                @endif
                @if ($receipt)
                    <x-filament::button color="gray" icon="heroicon-o-printer" wire:click="mountAction('printReceipt', { receipt: {{ $receipt->id }} })">Cetak nota</x-filament::button>
                @endif
                @if ($isReceiving && $goods->isNotEmpty())
                    <x-filament::button class="ms-auto" wire:click="saveDelivery">Simpan dan cetak nota</x-filament::button>
                @endif
            </div>
        @endif
    </div>
</li>
