@php
    use App\Enums\ConsignmentCountTiming;
    use App\Filament\Resources\Consignments\Suppliers\Pages\ServeConsignor;
    use App\Services\Consignment\ConsignmentCountService;
    use App\Support\ConsignmentQuantity;

    $laterDates = collect($this->sheet)->where('timing', ConsignmentCountTiming::Later->value)->pluck('due_on')->filter();
    $hasEarlyGoods = collect($this->sheet)->where('timing', '!=', ConsignmentCountTiming::Due->value)->isNotEmpty();
@endphp

<li class="space-y-4 py-5">
    @include('filament.consignment.serve.heading', ['number' => 2, 'title' => 'Hitung sisa barang'])

    @foreach ($countRows as $id => $row)
        @php
            $quantity = fn (int $amount): string => $row['is_weighed'] ? ConsignmentQuantity::format($row['goods'], $amount) : ConsignmentQuantity::number($row['goods'], $amount);
            $sold = ($row['sold'] < 0 ? 'Dikembalikan pembeli ' : 'Terjual ').$quantity(abs($row['sold']));
        @endphp

        <div wire:key="hitung-{{ $id }}" class="space-y-3 sm:ps-11">
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <div class="min-w-48 flex-1">
                    <p class="font-semibold">{{ $row['name'] }}</p>
                    <p class="text-gray-600 dark:text-gray-400">
                        @if ($row['expected'] < 0)
                            {{ $sold }}, lebih {{ $quantity(-$row['expected']) }} dari jumlah yang dititipkan. Catat penitipannya terlebih dahulu di langkah 1.
                        @else
                            {{ $sold }}, sisa menurut catatan {{ $quantity($row['expected']) }}
                        @endif
                    </p>
                    @if ($row['is_blocked'])
                        <p class="text-gray-600 dark:text-gray-400">Akan dihitung pada {{ \Carbon\CarbonImmutable::parse($row['due_on'])->translatedFormat('l, j F') }}.</p>
                    @elseif ($row['timing'] === ConsignmentCountTiming::AtClosing && ! $this->early)
                        <p class="text-gray-600 dark:text-gray-400">Dihitung saat toko tutup.</p>
                    @endif
                </div>

                @if ($canCount && ! $row['is_blocked'])
                    <div class="flex w-full items-center gap-3 sm:w-auto">
                        <label for="shelf.{{ $id }}" class="whitespace-nowrap text-gray-600 dark:text-gray-400">Sisa di rak</label>
                        {{-- Dikirim setelah selesai diketik, supaya pertanyaan sebabnya tidak muncul di tengah mengetik. --}}
                        <x-filament::input.wrapper class="min-w-0 flex-1 sm:w-44 sm:flex-none" :suffix="$row['unit']" :valid="! $errors->has('shelf.'.$id)">
                            <x-filament::input
                                type="text"
                                :inputmode="$row['is_weighed'] ? 'decimal' : 'numeric'"
                                autocomplete="off"
                                id="shelf.{{ $id }}"
                                wire:model.live.blur.enter="shelf.{{ $id }}"
                            />
                        </x-filament::input.wrapper>
                    </div>
                    {{-- Di HP, pesan di dekat tombol bisa berada di luar layar. --}}
                    @error('shelf.'.$id)
                        <p class="w-full font-medium text-danger-600 sm:hidden dark:text-danger-400">{{ $message }}</p>
                    @enderror
                @endif
            </div>

            @if ($canCount && $row['missing'] > 0)
                {{-- Disembunyikan selama angkanya diketik ulang, supaya tidak menampilkan kekurangan dari angka sebelumnya. --}}
                <div
                    role="group"
                    aria-labelledby="kurang-{{ $id }}"
                    wire:dirty.class="hidden"
                    wire:target="shelf.{{ $id }}"
                    class="space-y-3 rounded-xl bg-gray-50 p-4 dark:bg-white/5"
                >
                    <p id="kurang-{{ $id }}" @class(['font-medium', 'text-danger-600 dark:text-danger-400' => $errors->has('causes.'.$id)])>Kurang {{ ConsignmentQuantity::format($row['goods'], $row['missing']) }}. Pilih penyebabnya:</p>
                    <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
                        @if ($row['cause'] !== ServeConsignor::SEVERAL_CAUSES)
                            @include('filament.consignment.serve.select', [
                                'id' => "causes.{$id}",
                                'label' => 'Penyebab',
                                'options' => array_map(ucfirst(...), ConsignmentCountService::CAUSES),
                                'value' => $row['cause'],
                                'property' => "causes.{$id}",
                                'placeholder' => 'Pilih penyebab',
                                'hasError' => $errors->has("causes.{$id}"),
                            ])
                        @endif
                        @if ($row['missing'] > 1)
                            <div wire:key="beberapa-{{ $id }}" class="flex items-center gap-3">
                                <x-filament::toggle state="$wire.$entangle('hasSeveralCauses.{{ $id }}', true)" aria-labelledby="beberapa-{{ $id }}" />
                                <span id="beberapa-{{ $id }}">Lebih dari satu penyebab</span>
                            </div>
                        @endif
                    </div>

                    @if ($row['cause'] === ServeConsignor::SEVERAL_CAUSES)
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach (ConsignmentCountService::CAUSES as $cause => $label)
                                <label wire:key="sebab-{{ $id }}-{{ $cause }}" class="flex items-center justify-between gap-3">
                                    {{ ucfirst($label) }}
                                    <x-filament::input.wrapper class="w-36" :suffix="$row['unit']">
                                        <x-filament::input type="text" :inputmode="$row['is_weighed'] ? 'decimal' : 'numeric'" autocomplete="off" wire:model="causeQuantities.{{ $id }}.{{ $cause }}" />
                                    </x-filament::input.wrapper>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
            @elseif ($canCount && $row['missing'] < 0 && $row['expected'] >= 0)
                <p class="text-warning-700 dark:text-warning-400">
                    Lebih {{ ConsignmentQuantity::format($row['goods'], -$row['missing']) }} dari catatan. Mohon hitung ulang, karena kelebihan ini mengurangi pembayaran kepada penitip.
                </p>
            @endif
        </div>
    @endforeach

    <div class="space-y-4 sm:ps-11">
        @if ($countRows === [] && $this->countResult === null)
            <p class="text-gray-600 dark:text-gray-400">
                {{ $this->sheet === [] ? 'Tidak ada barang penitip di toko.' : 'Belum ada barang yang perlu dihitung.' }}
                @if ($laterDates->isNotEmpty())
                    Jadwal berikutnya {{ \Carbon\CarbonImmutable::parse($laterDates->min())->translatedFormat('l, j F') }}.
                @endif
            </p>
        @endif

        @if ($canCount)
            @if ($this->early)
                <label class="flex items-center gap-3">
                    <x-filament::input.checkbox class="shrink-0" wire:model.live="returnAll" />
                    Kembalikan seluruh sisa barang kepada penitip
                </label>
            @endif
        @elseif ($countRows !== [])
            <p class="text-gray-600 dark:text-gray-400">Penghitungan dilakukan oleh petugas toko.</p>
        @endif

        @include('filament.consignment.serve.message', ['fields' => ['shelf.*', 'causes.*', 'count'], 'success' => $this->countResult, 'dismiss' => "dismissMessage('count')"])

        @if ($canCount && ($countRows !== [] || $hasEarlyGoods))
            <div class="flex flex-wrap items-center gap-3">
                @if ($hasEarlyGoods && ! $this->early)
                    <x-filament::button color="gray" wire:click="$set('early', true)">Penitip meminta pembayaran sekarang</x-filament::button>
                @endif
                @if ($countRows !== [])
                    <div class="ms-auto flex flex-wrap justify-end gap-3">
                        @if ($this->early)
                            <x-filament::button color="gray" wire:click="$set('early', false)">Batal</x-filament::button>
                        @endif
                        <x-filament::button wire:click="saveCount">Simpan hasil hitungan</x-filament::button>
                    </div>
                @endif
            </div>
        @endif
    </div>
</li>
