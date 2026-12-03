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

<div class="{{ $card }}">
    <div class="h-1.5 bg-gradient-to-r from-primary-700 via-primary-500 to-warning-400"></div>

    <div class="flex flex-col gap-5 p-6 sm:flex-row sm:items-center">
        <div class="relative shrink-0">
            <div class="flex h-20 w-20 items-center justify-center overflow-hidden rounded-full bg-primary-600 text-2xl font-semibold text-white ring-4 ring-primary-100 dark:ring-primary-500/20">
                @if ($photoUrl)
                    <img src="{{ $photoUrl }}" alt="Foto {{ $member->full_name }}" class="h-full w-full object-cover" />
                @else
                    {{ $initials }}
                @endif
            </div>
            <span class="absolute bottom-1 right-1 h-4 w-4 rounded-full ring-2 ring-white dark:ring-gray-900 {{ $statusDot }}" title="{{ $status['label'] }}"></span>
        </div>

        <div class="min-w-0 flex-1">
            <h2 class="truncate text-2xl font-bold text-gray-950 dark:text-white">{{ $member->full_name }}</h2>
            <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-500 dark:text-gray-400">
                <span class="inline-flex items-center gap-1.5 font-medium text-gray-700 dark:text-gray-200">
                    <span class="h-2 w-2 rounded-full {{ $statusDot }}"></span>
                    {{ $status['label'] }}
                </span>
                <span class="text-gray-300 dark:text-gray-600">|</span>
                <span class="font-mono tracking-wide">{{ $member->member_number ?: 'Belum memiliki nomor anggota' }}</span>
            </div>
        </div>

        <div class="flex shrink-0 gap-2">
            @if (filled($member->phone))
                <a href="tel:{{ $member->phone }}" title="Telepon"
                   class="flex h-10 w-10 items-center justify-center rounded-full text-gray-500 ring-1 ring-gray-950/10 transition hover:bg-gray-50 hover:text-gray-700 dark:text-gray-400 dark:ring-white/20 dark:hover:bg-white/5">
                    <x-filament::icon icon="heroicon-m-phone" class="h-5 w-5" />
                </a>
            @endif
            @if ($whatsappUrl)
                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" title="WhatsApp"
                   class="flex h-10 w-10 items-center justify-center rounded-full text-gray-500 ring-1 ring-gray-950/10 transition hover:bg-gray-50 hover:text-gray-700 dark:text-gray-400 dark:ring-white/20 dark:hover:bg-white/5">
                    <x-filament::icon icon="heroicon-m-chat-bubble-left-ellipsis" class="h-5 w-5" />
                </a>
            @endif
        </div>
    </div>

    <dl class="grid divide-y divide-gray-100 border-t border-gray-100 bg-gray-50/60 sm:grid-cols-3 sm:divide-x sm:divide-y-0 dark:divide-white/10 dark:border-white/10 dark:bg-white/[0.02]">
        <div class="px-6 py-3">
            <dt class="text-xs text-gray-500 dark:text-gray-400">Bergabung</dt>
            <dd class="mt-0.5 text-sm font-semibold text-gray-950 dark:text-white">{{ $member->join_date?->translatedFormat('d M Y') ?? '-' }}</dd>
        </div>
        <div class="px-6 py-3">
            <dt class="text-xs text-gray-500 dark:text-gray-400">Lama Keanggotaan</dt>
            <dd class="mt-0.5 text-sm font-semibold text-gray-950 dark:text-white">{{ $membershipLength ?? '-' }}</dd>
        </div>
        <div class="px-6 py-3">
            <dt class="text-xs text-gray-500 dark:text-gray-400">Koperasi</dt>
            <dd class="mt-0.5 truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $cooperativeName ?? '-' }}</dd>
        </div>
    </dl>
</div>
