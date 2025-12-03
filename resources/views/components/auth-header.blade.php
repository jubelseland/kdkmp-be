@props([
'title',
'description',
'titleClass' => 'text-zinc-900',
'descriptionClass' => 'text-zinc-600',
])

<div class="flex w-full flex-col items-center gap-4 text-center">
    {{-- Logo sama seperti di navbar --}}
    <a href="{{ route('home') }}" class="-m-1.5 p-1.5 flex items-center gap-2">
        <img src="{{ asset('assets/landing-page/logo.svg') }}"
            alt="Koperasi Desa Merah Putih"
            class="h-16 w-auto">
    </a>

    <div class="flex w-full flex-col text-center">
        <flux:heading size="xl" class="{{ $titleClass }}">{{ $title }}</flux:heading>
        <flux:subheading class="{{ $descriptionClass }}">{{ $description }}</flux:subheading>
    </div>
</div>