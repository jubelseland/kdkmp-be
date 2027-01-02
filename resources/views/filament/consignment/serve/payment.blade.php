@php
    use App\Filament\Support\ConsignmentScreen;

    $amount = $this->due['amount'];
    $uncounted = $this->due['uncounted'];
    $isWaiting = $amount <= 0 && $uncounted > 0 && ! $settlement;
@endphp

<li class="space-y-4 py-5">
    @include('filament.consignment.serve.heading', [
        'number' => 3,
        'title' => 'Pembayaran',
        'aside' => match (true) {
            $amount > 0 => ConsignmentScreen::money($amount),
            $isWaiting => 'Menunggu hasil hitungan',
            $isPaymentMessageShown => 'Sudah dibayar',
            // Pesannya sudah ditutup, jadi statusnya ikut hilang.
            $settlement !== null => null,
            default => ConsignmentScreen::money(0),
        },
    ])

    <div class="space-y-4 sm:ps-11">
        @if ($amount < 0)
            <p class="text-warning-700 dark:text-warning-400">Potongan {{ ConsignmentScreen::money(-$amount) }} akan dikurangkan dari pembayaran berikutnya.</p>
        @elseif ($amount == 0.0 && $uncounted <= 0 && ! $isPaymentMessageShown)
            <p class="text-gray-600 dark:text-gray-400">Tidak ada yang perlu dibayar.</p>
        @endif

        @if ($amount != 0.0)
            {{ $this->paymentDetailsAction }}
        @endif

        @if ($amount > 0 || $isWaiting)
            @if ($canPay)
                @include('filament.consignment.serve.select', [
                    'id' => 'paymentMethod',
                    'label' => 'Cara pembayaran',
                    'options' => $methods,
                    'value' => $this->paymentMethod,
                    'property' => 'paymentMethod',
                    'placeholder' => 'Pilih cara pembayaran',
                ])

                @if ($this->due['store_debt'] > 0)
                    <p class="text-warning-700 dark:text-warning-400">Penitip memiliki tagihan belanja kredit {{ ConsignmentScreen::money($this->due['store_debt']) }}. Tagihan ini tidak dipotong otomatis.</p>
                @endif
            @else
                <p class="text-gray-600 dark:text-gray-400">Pembayaran dilakukan oleh Bendahara.</p>
            @endif
        @endif

        @include('filament.consignment.serve.message', [
            'fields' => ['payment'],
            'success' => $isPaymentMessageShown ? ConsignmentScreen::money($settlement->amount).' telah dibayarkan ('.$this::PAYMENT_METHODS[$settlement->method].') pukul '.$settlement->paid_at->format('H.i').'.' : null,
            'dismiss' => "dismissMessage('payment', {$settlement?->id})",
        ])

        @if (! $isWaiting && $uncounted > 0)
            <p class="text-gray-600 dark:text-gray-400">{{ ConsignmentScreen::money($uncounted) }} akan dibayarkan setelah sisa barang dihitung.</p>
        @endif

        @if ($settlement || ($canPay && ($amount > 0 || $isWaiting)))
            <div class="flex flex-wrap items-center gap-3">
                @if ($settlement)
                    <x-filament::button color="gray" icon="heroicon-o-printer" wire:click="mountAction('printSettlement', { settlement: {{ $settlement->id }} })">Cetak bukti bayar</x-filament::button>
                @endif
                @if ($canPay && ($amount > 0 || $isWaiting))
                    <x-filament::button class="ms-auto" wire:click="askPayment">Bayar</x-filament::button>
                @endif
            </div>
        @endif
    </div>
</li>
