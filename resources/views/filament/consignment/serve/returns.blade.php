@php
    use App\Support\ConsignmentQuantity;

    // Satu tombol biru per kotak: bila barangnya lebih dari satu, yang biru "Semua sudah diambil".
    $isSingle = $returns->count() === 1;
@endphp

<li class="space-y-4 py-5 sm:ps-11">
    <h2 class="text-base font-semibold">Barang retur belum diambil</h2>

    @foreach ($returns as $return)
        @php
            // Makanan basah diambil hari itu juga, tanpa menunggu penitip diberi tahu.
            $deadline = $return->pickup_deadline ?? ($return->product->consignment_category->isPickedUpSameDay() ? $return->returned_at->startOfDay() : null);
            $isLate = (bool) $deadline?->lt(today());
            $steps = collect([$this->markPickedUpAction, $this->discardAction, $this->markNotifiedAction])
                ->map(fn ($action) => $action(['return' => $return->id])->record($return)->color($isSingle && $action->getName() === 'markPickedUp' ? 'primary' : 'gray'))
                ->filter(fn ($action) => $action->isVisible())
                ->take(2);
        @endphp
        <div wire:key="retur-{{ $return->id }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
            <div class="min-w-48 flex-1">
                <p class="font-semibold">{{ $return->product->name }} {{ ConsignmentQuantity::format($return->product, $return->quantity) }}</p>
                <p @class(['text-gray-600 dark:text-gray-400' => ! $isLate, 'text-danger-600 dark:text-danger-400' => $isLate])>
                    {{ $deadline ? 'Batas ambil '.($deadline->isToday() ? 'hari ini' : $deadline->translatedFormat('j F Y')) : 'Penitip belum diberi tahu' }}
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                @foreach ($steps as $step)
                    {{ $step }}
                @endforeach
            </div>
        </div>
    @endforeach

    @if (! $isSingle)
        <div class="flex justify-end">
            {{ $this->markAllPickedUpAction }}
        </div>
    @endif
</li>
