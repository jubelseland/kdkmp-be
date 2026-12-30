@php
    use App\Filament\Support\ConsignmentScreen;
    use App\Models\Product;
    use App\Support\ConsignmentQuantity;

    $quantity = fn (array $item, string $key): string => ConsignmentQuantity::format(new Product(['unit' => $item['unit'], 'is_weighed' => $item['is_weighed']]), $item[$key]);
@endphp

<div class="space-y-3 rounded-xl border border-gray-200 p-4 text-sm dark:border-white/10">
    @foreach ($due['items'] as $item)
        <div>
            <p class="font-medium text-gray-950 dark:text-white">{{ $item['name'] }}</p>
            <dl class="mt-1 space-y-0.5 text-gray-600 dark:text-gray-400">
                @foreach ([['Terjual', 'sold', ''], ['Ganti rugi barang hilang atau rusak oleh toko', 'compensation', ''], ['Potongan retur pembeli dan kelebihan', 'deduction', '−']] as [$label, $key, $sign])
                    @if ($item["{$key}_quantity"] || $item["{$key}_amount"])
                        <div class="flex justify-between gap-4">
                            <dt>{{ $label }} {{ $quantity($item, "{$key}_quantity") }}</dt>
                            <dd class="tabular-nums">{{ $sign }}{{ ConsignmentScreen::money($item["{$key}_amount"]) }}</dd>
                        </div>
                    @endif
                @endforeach
                @php
                    $causes = collect(['lost_quantity' => 'hilang', 'store_damaged_quantity' => 'rusak karena toko', 'expired_quantity' => 'kedaluwarsa', 'damaged_quantity' => 'rusak wajar', 'surplus_quantity' => 'kelebihan di rak', 'returned_quantity' => 'dikembalikan'])
                        ->filter(fn (string $label, string $key): bool => $item[$key] > 0)
                        ->map(fn (string $label, string $key): string => $label.' '.$quantity($item, $key));
                @endphp
                @if ($causes->isNotEmpty())
                    <div>Hasil hitungan: {{ $causes->implode(', ') }}.</div>
                @endif
                @if (! $item['sold_quantity'])
                    <div>Tidak ada yang terjual.</div>
                @endif
            </dl>
        </div>
    @endforeach

    <div class="flex justify-between border-t border-gray-200 pt-3 text-base font-semibold text-gray-950 dark:border-white/10 dark:text-white">
        <span>Dibayar sekarang</span>
        <span class="tabular-nums">{{ ConsignmentScreen::money($due['amount']) }}</span>
    </div>

    @if ($due['uncounted'] != 0.0)
        <p class="text-warning-600 dark:text-warning-400">
            {{ ConsignmentScreen::money($due['uncounted']) }} belum dapat dibayar karena sisa barang belum dihitung.
        </p>
    @endif

    @if ($due['store_debt'] > 0)
        <p class="text-warning-600 dark:text-warning-400">
            Penitip memiliki tagihan belanja kredit {{ ConsignmentScreen::money($due['store_debt']) }}. Tagihan ini tidak dipotong otomatis.
        </p>
    @endif
</div>
