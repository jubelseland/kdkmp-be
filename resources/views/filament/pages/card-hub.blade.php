{{-- Halaman kartu; isi dan urutannya di App\Filament\Navigation\CooperativeHubs. --}}
<x-filament-panels::page>
    <ul class="app-hub">
        @foreach ($cards as $class => $card)
            <li>
                <a href="{{ $class::getNavigationUrl() }}" class="app-hub-card"
                    @if (\Filament\Support\Facades\FilamentView::hasSpaMode($class::getNavigationUrl())) wire:navigate @endif>
                    <span class="app-hub-icon">
                        <x-filament::icon :icon="$card['icon']" class="h-6 w-6" />
                    </span>
                    <span class="app-hub-text">
                        <span class="app-hub-title">{{ $card['label'] }}</span>
                        <span class="app-hub-description">{{ $card['description'] }}</span>
                    </span>
                    <x-filament::icon icon="heroicon-m-chevron-right" class="app-hub-arrow" />
                </a>
            </li>
        @endforeach
    </ul>
</x-filament-panels::page>
