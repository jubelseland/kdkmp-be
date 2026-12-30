{{-- Tombol pilihan; yang terpilih bertanda centang, supaya beda dari tombol simpan. $label, $isChosen, $click, $id. --}}
<button
    type="button"
    @isset($id) id="{{ $id }}" @endisset
    aria-pressed="{{ $isChosen ? 'true' : 'false' }}"
    wire:click="{{ $click }}"
    @class([
        'flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600',
        'bg-primary-50 text-primary-700 ring-2 ring-primary-600 dark:bg-primary-400/10 dark:text-primary-300 dark:ring-primary-400' => $isChosen,
        'bg-white text-gray-950 ring-1 ring-gray-300 hover:bg-gray-50 dark:bg-white/5 dark:text-white dark:ring-white/20 dark:hover:bg-white/10' => ! $isChosen,
    ])
>
    @if ($isChosen)
        <x-filament::icon icon="heroicon-m-check" class="size-4" />
    @endif
    {{ $label }}
</button>
