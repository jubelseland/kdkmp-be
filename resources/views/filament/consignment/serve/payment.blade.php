@php
    use App\Filament\Support\ConsignmentScreen;

    $amount = $this->due['amount'];
    $uncounted = $this->due['uncounted'];
    $isWaiting = $amount <= 0 && $uncounted > 0 && ! $settlement;
@endphp

<li class="space-y-4 py-5">
    @include('filament.consignment.serve.heading', [
        'number' => 2,
        'title' => 'Pembayaran',
        'aside' => match (true) {
            $amount > 0 => ConsignmentScreen::money($amount),
            $isWaiting => 'Menunggu hasil hitungan',
            $settlement !== null => 'Sudah dibayar',
            default => ConsignmentScreen::money(0),
        },
    ])

    <div class="space-y-4 sm:ps-11">
        @if ($amount < 0)
            <p class="text-warning-700 dark:text-warning-400">Potongan {{ ConsignmentScreen::money(-$amount) }} akan dikurangkan dari pembayaran berikutnya.</p>
        @elseif ($amount == 0.0 && $uncounted <= 0 && ! $settlement)
            <p class="text-gray-600 dark:text-gray-400">Tidak ada yang perlu dibayar.</p>
        @endif

        @if ($amount != 0.0)
            {{ $this->paymentDetailsAction }}
        @endif

        @if ($amount > 0 || $isWaiting)
            @if ($canPay)
                <div class="flex flex-wrap gap-3" role="group" aria-label="Cara pembayaran">
                    @foreach ($methods as $method => $label)
                        @include('filament.consignment.serve.choice', [
                            'label' => $label,
                            'isChosen' => $this->paymentMethod === $method,
                            'click' => "\$set('paymentMethod', '{$method}')",
                        ])
                    @endforeach
                </div>

                @if ($this->due['store_debt'] > 0)
                    <p class="text-warning-700 dark:text-warning-400">Penitip memiliki tagihan belanja kredit {{ ConsignmentScreen::money($this->due['store_debt']) }}. Tagihan ini tidak dipotong otomatis.</p>
                @endif

                <x-filament::button wire:click="askPayment">Bayar</x-filament::button>
            @else
                <p class="text-gray-600 dark:text-gray-400">Pembayaran dilakukan oleh Bendahara.</p>
            @endif
        @endif

        @include('filament.consignment.serve.message', [
            'fields' => ['payment'],
            'success' => $settlement ? ConsignmentScreen::money($settlement->amount).' telah dibayarkan ('.$this::PAYMENT_METHODS[$settlement->method].') pukul '.$settlement->paid_at->format('H.i').'.' : null,
        ])

        @if ($settlement)
            <x-filament::button color="gray" icon="heroicon-o-printer" wire:click="mountAction('printSettlement', { settlement: {{ $settlement->id }} })">Cetak bukti bayar</x-filament::button>
        @endif

        @if (! $isWaiting && $uncounted > 0)
            <p class="text-gray-600 dark:text-gray-400">{{ ConsignmentScreen::money($uncounted) }} akan dibayarkan setelah sisa barang dihitung.</p>
        @endif
    </div>
</li>
