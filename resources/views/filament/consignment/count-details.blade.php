@php
    use App\Filament\Support\ConsignmentScreen;
    use App\Support\ConsignmentQuantity;

    $columns = [
        'system_quantity' => 'Catatan',
        'shelf_quantity' => 'Di rak',
        'expired_quantity' => 'Kedaluwarsa',
        'damaged_quantity' => 'Rusak wajar',
        'store_damaged_quantity' => 'Rusak karena toko',
        'lost_quantity' => 'Hilang',
        'surplus_quantity' => 'Kelebihan',
        'returned_quantity' => 'Dikembalikan',
    ];
@endphp

<div class="space-y-4 text-sm">
    @foreach ($count->items as $item)
        <div class="rounded-xl border border-gray-200 p-4 dark:border-white/10">
            <p class="font-medium text-gray-950 dark:text-white">{{ $item->product->name }}</p>
            <dl class="mt-2 grid grid-cols-2 gap-x-6 gap-y-1 text-gray-600 sm:grid-cols-4 dark:text-gray-400">
                @foreach ($columns as $column => $label)
                    @if ($item->{$column} || in_array($column, ['system_quantity', 'shelf_quantity'], true))
                        <div>
                            <dt class="text-xs">{{ $label }}</dt>
                            <dd class="tabular-nums text-gray-950 dark:text-white">{{ ConsignmentQuantity::format($item->product, $item->{$column}) }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
            <p class="mt-2 text-gray-600 dark:text-gray-400">
                Terjual {{ ConsignmentQuantity::format($item->product, $item->sold_quantity) }}, hak penitip {{ ConsignmentScreen::money($item->sold_amount) }}.
                @if ((float) $item->compensation_amount > 0)
                    Ganti rugi {{ ConsignmentScreen::money($item->compensation_amount) }}.
                @endif
            </p>
        </div>
    @endforeach

    @if (filled($count->notes))
        <p class="text-gray-600 dark:text-gray-400">Catatan: {{ $count->notes }}</p>
    @endif
</div>
