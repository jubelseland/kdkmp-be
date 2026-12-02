@php
    /** @var \App\Models\MemberBankAccount $account */
    $account = $getRecord();
    // Inisial tanpa kata "Bank": "Bank BRI" jadi BRI, "BCA" jadi BCA, "Mandiri Syariah" jadi MS.
    $bankWords = preg_split('/\s+/', trim((string) preg_replace('/^bank\s+/i', '', (string) $account->bank_name)), -1, PREG_SPLIT_NO_EMPTY);
    $initials = mb_strtoupper(
        count($bankWords) > 1
            ? collect($bankWords)->take(3)->map(fn (string $word): string => mb_substr($word, 0, 1))->implode('')
            : mb_substr($bankWords[0] ?? '?', 0, 3),
    );
@endphp

{{-- text-start: pembungkus kartu dari Filament berupa <button>, yang meratakan teks ke tengah. --}}
<div class="flex w-full items-start gap-4 text-start">
    {{-- Kotak inisial bank, pengganti logo (logo per bank tidak tersimpan di data). --}}
    <div
        class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-white text-sm font-bold tracking-wide text-primary-600 shadow-sm ring-1 ring-gray-950/10 dark:bg-gray-900 dark:text-primary-400 dark:ring-white/20"
    >
        {{ $initials }}
    </div>

    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-2">
            <h3 class="truncate text-lg font-semibold text-gray-950 dark:text-white">
                {{ $account->bank_name }}
            </h3>

            @if ($account->is_primary)
                <x-filament::badge color="success" icon="heroicon-m-check">Utama</x-filament::badge>
            @endif

            @unless ($account->is_active)
                <x-filament::badge color="gray">Nonaktif</x-filament::badge>
            @endunless
        </div>

        <div x-data="{ copied: false }" class="mt-1 flex items-center gap-2">
            <span class="font-mono text-base tracking-wider text-gray-700 dark:text-gray-200">
                {{ $account->account_number }}
            </span>

            {{-- Bukan <button>: Filament membungkus isi kartu dengan <button> (kartu bisa diklik), dan
                 button di dalam button membuat browser menutup kartu lebih awal. --}}
            <span
                role="button"
                tabindex="0"
                title="Salin nomor rekening"
                class="cursor-pointer text-gray-400 transition hover:text-gray-600 dark:hover:text-gray-300"
                x-on:click.stop.prevent="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($account->account_number) }}); copied = true; setTimeout(() => (copied = false), 1500)"
            >
                <x-filament::icon icon="heroicon-m-clipboard-document" class="h-4 w-4" x-show="! copied" />
                <x-filament::icon icon="heroicon-m-check" class="h-4 w-4 text-success-600" x-show="copied" x-cloak />
            </span>
        </div>

        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">a.n. {{ $account->account_holder_name }}</p>

        @if (filled($account->description))
            <p class="mt-2 line-clamp-2 text-xs text-gray-400 dark:text-gray-500">{{ $account->description }}</p>
        @endif
    </div>
</div>
