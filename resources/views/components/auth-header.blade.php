@props([
'title',
'description',
'titleClass' => 'text-zinc-900',
'descriptionClass' => 'text-zinc-600',
'kdkmp' => null,
'asn' => false,
])

<div class="flex w-full flex-col items-center gap-4 text-center">
    <a href="{{ route('home') }}" class="-m-1.5 p-1.5 flex items-center gap-2">
        <img src="{{ asset('assets/logos/logo-digikop-mark.svg') }}"
            alt="DIGIKOP KORPRI Banten"
            width="671" height="574"
            class="h-16 w-auto">
    </a>

    <div class="flex w-full flex-col text-center">
        <flux:heading size="xl" class="{{ $titleClass }}">{{ $title }}</flux:heading>
        <flux:subheading class="{{ $descriptionClass }}">{{ $description }}</flux:subheading>
    </div>
</div>