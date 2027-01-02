{{-- Pesan di atas tombol: yang salah berwarna merah, yang berhasil hijau. $fields: isian yang diperiksa, $success, $dismiss: tindakan tombol X. --}}
@php
    $failure = collect($fields)->map(fn (string $field): string => $errors->first($field))->first(filled(...));
    // Di HP pesan ini sudah tampil di dekat isiannya.
    $isNearField = $errors->hasAny(['shelf.*', 'deliveries.*', 'expiryDates.*']);
@endphp

<div aria-live="polite">
    @if ($failure)
        <p @class(['font-medium text-danger-600 dark:text-danger-400', 'max-sm:hidden' => $isNearField])>{{ $failure }}</p>
    @elseif (filled($success ?? null))
        <p class="flex items-center gap-2 font-medium text-success-700 dark:text-success-400">
            <x-filament::icon icon="heroicon-m-check-circle" class="size-6 shrink-0" />
            {{ $success }}
            <x-filament::icon-button icon="heroicon-m-x-mark" color="gray" size="sm" label="Tutup pesan" :wire:click="$dismiss" />
        </p>
    @endif
</div>
