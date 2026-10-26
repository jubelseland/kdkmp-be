@php
    $files = collect($getState() ?? [])
        ->filter()
        ->values()
        ->map(fn (string $path, int $index): array => [
            'url' => \App\Support\MediaUrl::fromKey($path),
            'extension' => strtoupper(pathinfo($path, PATHINFO_EXTENSION)),
            'is_pdf' => strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf',
            'label' => 'Lampiran '.($index + 1),
        ]);
@endphp

<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    @if ($files->isEmpty())
        <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada lampiran.</p>
    @else
        <ul class="grid gap-2 sm:grid-cols-2">
            @foreach ($files as $file)
                <li>
                    <a
                        href="{{ $file['url'] }}"
                        target="_blank"
                        rel="noopener"
                        class="flex items-center gap-3 rounded-lg border border-gray-200 px-3 py-2 text-sm transition hover:bg-gray-50 dark:border-white/10 dark:hover:bg-white/5"
                    >
                        <x-filament::icon
                            :icon="$file['is_pdf'] ? 'heroicon-o-document-text' : 'heroicon-o-photo'"
                            @class([
                                'h-6 w-6 shrink-0',
                                'text-danger-500' => $file['is_pdf'],
                                'text-primary-500' => ! $file['is_pdf'],
                            ])
                        />
                        <span class="flex-1 font-medium text-gray-950 dark:text-white">{{ $file['label'] }}</span>
                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ $file['extension'] }}</span>
                        <x-filament::icon icon="heroicon-o-arrow-top-right-on-square" class="h-4 w-4 text-gray-400" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-dynamic-component>
