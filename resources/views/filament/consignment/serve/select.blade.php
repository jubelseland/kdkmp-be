{{-- Drop down dengan gaya aplikasi; daftar bawaan peramban tampilannya kaku. $id, $label, $options, $value, $property, $placeholder, $hasError. --}}
@php
    $hasValue = array_key_exists((string) $value, $options);
@endphp

<x-filament::dropdown placement="bottom-start" width="fi-width-3xs" :offset="4" wire:key="pilihan-{{ $id }}" class="w-64 max-w-full">
    <x-slot name="trigger">
        <button
            type="button"
            id="{{ $id }}"
            aria-label="{{ $label }}: {{ $hasValue ? $options[$value] : $placeholder }}"
            @class([
                'flex w-full items-center justify-between gap-3 rounded-lg bg-white px-3 py-2 text-start text-sm shadow-sm ring-1 transition hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 aria-expanded:ring-2 aria-expanded:ring-primary-600 dark:bg-white/5 dark:hover:bg-white/10 dark:focus-visible:ring-primary-500 dark:aria-expanded:ring-primary-500',
                'ring-gray-950/10 dark:ring-white/20' => ! ($hasError ?? false),
                'ring-danger-600 dark:ring-danger-500' => $hasError ?? false,
            ])
        >
            <span @class(['truncate', 'text-gray-500 dark:text-gray-400' => ! $hasValue, 'font-medium' => $hasValue])>{{ $hasValue ? $options[$value] : $placeholder }}</span>
            <x-filament::icon icon="heroicon-m-chevron-down" class="size-5 shrink-0 text-gray-400" />
        </button>
    </x-slot>

    <x-filament::dropdown.list>
        @foreach ($options as $key => $option)
            <x-filament::dropdown.list.item
                wire:click="$set('{{ $property }}', '{{ $key }}')"
                x-on:click="close"
                role="menuitemradio"
                aria-checked="{{ (string) $value === (string) $key ? 'true' : 'false' }}"
                :color="(string) $value === (string) $key ? 'primary' : 'gray'"
                :loading-indicator="false"
            >
                <span class="flex items-center justify-between gap-3">
                    {{ $option }}
                    @if ((string) $value === (string) $key)
                        <x-filament::icon icon="heroicon-m-check" class="size-5 shrink-0" />
                    @endif
                </span>
            </x-filament::dropdown.list.item>
        @endforeach
    </x-filament::dropdown.list>
</x-filament::dropdown>
