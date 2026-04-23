<div class="rounded-md bg-white p-2 shadow">
    <div class="text-sm font-semibold text-gray-900">
        {{ $title }}
    </div>

    @if (filled($subtitle ?? null))
        <div class="text-xs text-gray-600">
            {{ $subtitle }}
        </div>
    @endif

    @if (filled($badge ?? null))
        <div
            class="mt-1 inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-medium text-white"
            style="background: {{ $badgeColor ?? '#dc2626' }}"
        >
            {{ $badge }}
        </div>
    @endif
</div>

