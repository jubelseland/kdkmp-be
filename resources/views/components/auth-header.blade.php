@props([
'title',
'description',
'titleClass' => 'text-zinc-900',
'descriptionClass' => 'text-zinc-600',
'kdkmp' => null,
'asn' => false,
])

@php
    // Prop eksplisit dari komponen Livewire — jangan andalkan routeIs saat update AJAX.
    $isKdkmpAuth = $kdkmp ?? \App\Support\AuthPortal::fromRequest() === \App\Support\AuthPortal::KDKMP;
    if ($asn) {
        $logoSrc = null;
        $logoAlt = 'KPRI KORPRI Banten';
    } elseif ($isKdkmpAuth) {
        $logoSrc = asset('assets/logos/logo-auth-kdkmp.webp');
        $logoAlt = 'Koperasi Merah Putih Kabupaten Tangerang';
    } else {
        $logoSrc = asset('assets/logos/logo-auth-eksisting.webp');
        $logoAlt = 'Portal Koperasi Umum Kabupaten Tangerang';
    }
@endphp

<div class="flex w-full flex-col items-center gap-4 text-center">
    <a href="{{ route('home') }}" class="-m-1.5 p-1.5 flex items-center gap-2">
        @if($asn)
        <span class="flex items-center gap-3">
            <img src="{{ asset('assets/logos/lambang-banten-hd.webp') }}" alt="Lambang Provinsi Banten" width="608" height="640" class="h-16 w-auto">
            <img src="{{ asset('assets/logos/logo-korpri.svg') }}" alt="Logo KORPRI" width="640" height="640" class="h-[4.5rem] w-auto">
        </span>
        @else
        <img src="{{ $logoSrc }}"
            alt="{{ $logoAlt }}"
            class="h-16 w-auto">
        @endif
    </a>

    <div class="flex w-full flex-col text-center">
        <flux:heading size="xl" class="{{ $titleClass }}">{{ $title }}</flux:heading>
        <flux:subheading class="{{ $descriptionClass }}">{{ $description }}</flux:subheading>
    </div>
</div>