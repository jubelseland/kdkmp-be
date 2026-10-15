<div class="space-y-4">
    @forelse ($submissions as $submission)
        <div class="rounded-lg border border-gray-200 p-4 dark:border-white/10">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm font-medium text-gray-950 dark:text-white">
                    {{ $submission->submitted_at?->translatedFormat('d M Y H:i') }}
                    <span class="font-normal text-gray-500 dark:text-gray-400">
                        oleh {{ $submission->submittedBy?->name ?? '-' }}
                    </span>
                </p>
                <x-filament::badge :color="$submission->status->color()">
                    {{ $submission->status->label() }}
                </x-filament::badge>
            </div>

            <p class="mt-2 text-sm whitespace-pre-line text-gray-700 dark:text-gray-300">{{ $submission->notes }}</p>

            <ul class="mt-3 space-y-1">
                @foreach ($submission->files() as $file)
                    <li>
                        <a href="{{ $file['url'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-sm text-primary-600 hover:underline dark:text-primary-400">
                            <x-filament::icon icon="heroicon-o-paper-clip" class="h-4 w-4" />
                            {{ $file['name'] }}
                        </a>
                    </li>
                @endforeach
            </ul>

            @if ($submission->reviewed_at)
                <div class="mt-3 rounded-md bg-gray-50 p-3 text-sm dark:bg-white/5">
                    <p class="font-medium text-gray-950 dark:text-white">
                        Verifikasi Dinas — {{ $submission->reviewed_at->translatedFormat('d M Y H:i') }}
                        @if ($submission->reviewedBy)
                            oleh {{ $submission->reviewedBy->name }}
                        @endif
                    </p>
                    @if (filled($submission->review_notes))
                        <p class="mt-1 whitespace-pre-line text-gray-700 dark:text-gray-300">{{ $submission->review_notes }}</p>
                    @endif
                </div>
            @endif
        </div>
    @empty
        <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada pengajuan.</p>
    @endforelse
</div>
