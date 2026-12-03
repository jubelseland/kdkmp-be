{{--
    Satu baris informasi: ikon kecil, label di kiri, nilai di kanan, dengan garis pemisah tipis.
    Parameter: icon, label, value, href (opsional), stacked (opsional: nilai di bawah label, untuk teks panjang).
--}}
@php($stacked = $stacked ?? false)

<div class="flex items-start gap-3 border-b border-gray-100 py-3 dark:border-white/10">
    <x-filament::icon :icon="$icon" class="mt-0.5 h-5 w-5 shrink-0 text-gray-400 dark:text-gray-500" />

    <div @class([
        'min-w-0 flex-1',
        'sm:flex sm:items-baseline sm:justify-between sm:gap-4' => ! $stacked,
    ])>
        <dt class="shrink-0 text-sm text-gray-500 dark:text-gray-400">{{ $label }}</dt>

        <dd @class([
            'min-w-0 text-sm',
            'sm:text-right' => ! $stacked,
            'mt-1' => $stacked,
        ])>
            @if (blank($value))
                <span class="text-gray-400 dark:text-gray-500">-</span>
            @elseif (! empty($href))
                <a href="{{ $href }}" @if (str_starts_with($href, 'http')) target="_blank" rel="noopener" @endif
                   class="break-words font-medium text-primary-600 hover:underline dark:text-primary-400">{{ $value }}</a>
            @else
                <span class="break-words font-medium text-gray-950 dark:text-white">{{ $value }}</span>
            @endif
        </dd>
    </div>
</div>
