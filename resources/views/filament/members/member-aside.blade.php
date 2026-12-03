@php
    $data = \App\Filament\Resources\Members\Support\MemberProfile::for($getRecord());
    extract($data);

    $rupiah = fn (float $value): string => 'Rp ' . number_format($value, 0, ',', '.');
    $barColors = ['bg-primary-500', 'bg-success-500', 'bg-warning-500', 'bg-info-500', 'bg-gray-400'];
    $statusDot = match ($status['color']) {
        'success' => 'bg-success-500',
        'warning' => 'bg-warning-500',
        'danger' => 'bg-danger-500',
        default => 'bg-gray-400',
    };
    $editUrl = \App\Filament\Resources\Members\MemberResource::canEdit($member)
        ? \App\Filament\Resources\Members\MemberResource::getUrl('edit', ['record' => $member])
        : null;
    $card = 'overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10';
@endphp

<div class="flex flex-col gap-6">
    <div class="{{ $card }}">
    <div class="px-6 pt-5">
        <h3 class="text-base font-semibold text-gray-950 dark:text-white">Kartu Anggota</h3>
        <p class="text-sm text-gray-500 dark:text-gray-400">Tekan Kode QR untuk membalik kartu</p>
    </div>

    <div class="p-6">
        @include('filament.members.partials.member-card')
    </div>
</div>

<div class="{{ $card }} p-6">
    <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Simpanan</p>
    <p class="mt-1 text-2xl font-bold text-gray-950 dark:text-white">{{ $rupiah($totalSavings) }}</p>

    <div class="mt-4 flex h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
        @if ($totalSavings > 0)
            @foreach ($savings as $balance)
                <div class="{{ $barColors[$loop->index % count($barColors)] }}" style="width: {{ round($balance / $totalSavings * 100, 2) }}%"></div>
            @endforeach
        @endif
    </div>

    <ul class="mt-4 space-y-2 text-sm">
        @foreach ($savings as $name => $balance)
            <li class="flex items-center justify-between gap-2">
                <span class="flex items-center gap-2 text-gray-500 dark:text-gray-400">
                    <span class="h-2 w-2 rounded-full {{ $barColors[$loop->index % count($barColors)] }}"></span>
                    {{ $name }}
                </span>
                <span class="font-semibold text-gray-950 dark:text-white">{{ $rupiah($balance) }}</span>
            </li>
        @endforeach
    </ul>
</div>

<div class="{{ $card }} p-6">
    <div class="flex items-start justify-between gap-4">
        <div>
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Sisa Pinjaman</p>
            <p class="mt-1 text-2xl font-bold text-gray-950 dark:text-white">{{ $rupiah($remainingLoan) }}</p>
        </div>
        <p class="text-right text-sm text-gray-500 dark:text-gray-400">
            <span class="block text-2xl font-bold text-gray-950 dark:text-white">{{ $activeLoans }}</span>
            pinjaman berjalan
        </p>
    </div>
    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
        {{ $nextDue ? 'Angsuran berikutnya jatuh tempo ' . $nextDue->translatedFormat('d F Y') : 'Tidak ada angsuran yang menunggu' }}
    </p>
</div>
</div>
