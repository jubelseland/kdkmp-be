@php
    $photos = collect($getState() ?? [])
        ->filter()
        ->values()
        ->map(fn (string $path): ?string => \App\Support\MediaUrl::fromKey($path))
        ->filter()
        ->values();
@endphp

<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    @if ($photos->isEmpty())
        <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada foto kegiatan.</p>
    @else
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($photos as $index => $url)
                <a
                    href="{{ $url }}"
                    target="_blank"
                    rel="noopener"
                    class="group block aspect-square overflow-hidden rounded-lg border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5"
                >
                    <img
                        src="{{ $url }}"
                        alt="Foto kegiatan {{ $index + 1 }}"
                        loading="lazy"
                        class="h-full w-full object-cover transition group-hover:scale-105"
                    />
                </a>
            @endforeach
        </div>
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Klik foto untuk membuka ukuran penuh.</p>
    @endif
</x-dynamic-component>
