{{-- Judul langkah dengan nomor bulat. $number, $title, $aside: teks di kanan. --}}
<div class="flex items-center gap-3">
    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-gray-100 text-sm font-semibold dark:bg-white/10" aria-hidden="true">{{ $number }}</span>
    <h2 class="flex-1 text-base font-semibold">{{ $title }}</h2>
    @isset($aside)
        <p class="text-right text-base font-semibold tabular-nums" aria-live="polite">{{ $aside }}</p>
    @endisset
</div>
