@php
    $lat = $lat ?? null;
    $lng = $lng ?? null;

    $googleMapsUrl = ($lat !== null && $lng !== null)
        ? ('https://www.google.com/maps/search/?api=1&query=' . $lat . ',' . $lng)
        : null;
@endphp

<div class="kdmp-map-popup w-[260px] p-3">
    <div class="pr-12 text-sm font-semibold leading-snug text-gray-900">
        {{ $title }}
    </div>

    @if (filled($subtitle ?? null))
        <div class="mt-0.5 text-xs text-gray-600">
            {{ $subtitle }}
        </div>
    @endif

    @if (filled($address ?? null))
        <div class="mt-2 text-xs text-gray-700">
            {{ $address }}
        </div>
    @endif

    @if (filled($phone ?? null) || filled($email ?? null))
        <div class="mt-2 space-y-1 text-xs text-gray-700">
            @if (filled($phone ?? null))
                <div>
                    <span class="font-medium text-gray-900">Telepon:</span>
                    <a class="text-primary-600 hover:underline" href="tel:{{ $phone }}">{{ $phone }}</a>
                </div>
            @endif

            @if (filled($email ?? null))
                <div>
                    <span class="font-medium text-gray-900">Email:</span>
                    <a class="text-primary-600 hover:underline" href="mailto:{{ $email }}">{{ $email }}</a>
                </div>
            @endif
        </div>
    @endif

    <div class="mt-3">
        @if ($googleMapsUrl)
            <a
                href="{{ $googleMapsUrl }}"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex w-full items-center justify-center rounded-md bg-primary-600 px-3 py-2 text-xs font-semibold text-white hover:bg-primary-500"
            >
                Buka di Google Maps
            </a>
        @endif
    </div>
</div>

