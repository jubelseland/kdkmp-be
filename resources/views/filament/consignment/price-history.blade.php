<ul class="divide-y divide-gray-200 text-sm dark:divide-white/10">
    @foreach ($terms as $term)
        <li class="flex justify-between gap-4 py-2">
            <span>
                <span class="font-medium text-gray-950 dark:text-white">{{ $term->describe() }}</span>
                <span class="block text-gray-500 dark:text-gray-400">
                    {{ $term->effective_from->translatedFormat('d M Y H:i') }} · {{ $term->changer?->name ?? '-' }}
                </span>
            </span>
            <span class="text-right tabular-nums">
                {{ \App\Filament\Support\ConsignmentScreen::money($term->selling_price) }}
                @if ($term->member_selling_price !== null)
                    <span class="block text-gray-500 dark:text-gray-400">Anggota {{ \App\Filament\Support\ConsignmentScreen::money($term->member_selling_price) }}</span>
                @endif
            </span>
        </li>
    @endforeach
</ul>
