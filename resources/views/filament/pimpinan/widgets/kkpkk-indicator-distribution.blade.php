<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Sebaran per indikator
        </x-slot>

        <x-slot name="description">
            Jumlah KDKMP di tiap kategori untuk {{ $indicator ? 'indikator '.$indicator->label() : 'setiap indikator' }}. Indikator dengan angka Tidak Sehat terbanyak paling perlu perhatian.
        </x-slot>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[32rem] text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-left dark:border-white/10">
                        <th class="py-2 pe-4 font-semibold text-gray-950 dark:text-white">Indikator</th>
                        @foreach ($categories as $category)
                            <th class="px-2 py-2 text-center font-semibold {{ $category->cardTone()['badge'] }}">
                                {{ $category->label() }}
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr class="border-b border-gray-100 last:border-0 dark:border-white/5">
                            <td class="py-2 pe-4 text-gray-950 dark:text-white">{{ $row['label'] }}</td>
                            @foreach ($categories as $category)
                                @php($count = $row['counts'][$category->value] ?? 0)
                                <td @class([
                                    'px-2 py-2 text-center tabular-nums',
                                    'font-bold '.$category->cardTone()['value'] => $count > 0,
                                    'text-gray-400 dark:text-gray-500' => $count === 0,
                                ])>
                                    {{ number_format($count, 0, ',', '.') }}
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
