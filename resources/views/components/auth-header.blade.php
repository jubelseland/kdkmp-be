@props([
'title',
'description',
'titleClass' => 'text-zinc-900',
'descriptionClass' => 'text-zinc-600',
'kdkmp' => null,
])

@php
    // Prop eksplisit dari komponen Livewire — jangan andalkan routeIs saat update AJAX.
    $isKdkmpAuth = $kdkmp ?? \App\Support\AuthPortal::fromRequest() === \App\Support\AuthPortal::KDKMP;
    $logoSrc = $isKdkmpAuth
        ? asset('assets/logos/logo-auth-kdkmp.webp')
        : asset('assets/logos/logo-auth-eksisting.webp');
    $logoAlt = $isKdkmpAuth
        ? 'Koperasi Merah Putih Kabupaten Tangerang'
        : 'Portal Koperasi Umum Kabupaten Tangerang';
@endphp

<div class="flex w-full flex-col items-center gap-4 text-center">
    <a href="{{ route('home') }}" class="-m-1.5 p-1.5 flex items-center gap-2">
        <img src="{{ $logoSrc }}"
            alt="{{ $logoAlt }}"
            class="h-16 w-auto">
    </a>

    <div class="flex w-full flex-col text-center">
        <flux:heading size="xl" class="{{ $titleClass }}">{{ $title }}</flux:heading>
        <flux:subheading class="{{ $descriptionClass }}">{{ $description }}</flux:subheading>
    </div>
</div>