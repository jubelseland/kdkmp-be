@props([
    'href' => null,
    'size' => 'default',
    'label' => 'Unduh di Google Play',
    'loading' => 'lazy',
])

@php
    $href ??= config('app.mobile_apps.member');

    $heightClass = match ($size) {
        'sm' => 'h-9',
        'md' => 'h-12',
        'lg' => 'h-14 sm:h-16',
        default => 'h-11 sm:h-12',
    };
@endphp

<a
    href="{{ $href }}"
    target="_blank"
    rel="noopener noreferrer"
    aria-label="{{ $label }}"
    {{ $attributes->class([
        'inline-block overflow-visible rounded-md transition duration-200 hover:scale-[1.02] hover:opacity-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white/80',
    ]) }}
>
    <img
        src="{{ asset('assets/images/img-google-play.svg') }}"
        alt=""
        aria-hidden="true"
        class="{{ $heightClass }} w-auto max-w-none object-contain"
        loading="{{ $loading }}"
    />
</a>
