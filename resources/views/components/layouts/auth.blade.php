@php
    $portal = \App\Support\AuthPortal::fromRequest();
@endphp

@if ($portal)
    <x-layouts.auth.split :title="$title ?? null">
        {{ $slot }}
    </x-layouts.auth.split>
@else
    <x-layouts.auth.asn :title="$title ?? null">
        {{ $slot }}
    </x-layouts.auth.asn>
@endif
