@props([
    'size' => 'md',
    'variant' => 'default',
    'loading' => 'lazy',
])

@php
    $sizeClass = match ($size) {
        'sm' => 'h-8',
        'lg' => 'h-14',
        default => 'h-12',
    };

    $logoPath = match ($variant) {
        'light' => 'assets/logos/logo-simkopdes-light.webp',
        default => 'assets/logos/logo-simkopdes.webp',
    };
@endphp

<img
    src="{{ asset($logoPath) }}"
    alt="SIMKOPDES — Sistem Informasi Manajemen Koperasi Desa/Kelurahan Merah Putih"
    loading="{{ $loading }}"
    {{ $attributes->merge(['class' => "{$sizeClass} w-auto object-contain"]) }}
/>
