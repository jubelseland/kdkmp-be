{{-- Bar tab halaman Pengaturan panel koperasi; susunannya di App\Filament\Navigation\CooperativeSettings. --}}
<div @class(['app-settings', 'app-settings-list' => $isList])>
    <p class="app-settings-title">{{ \App\Filament\Navigation\CooperativeSettings::MENU_LABEL }}</p>

    <x-filament::tabs class="app-settings-tabs" label="Bagian pengaturan">
        @foreach ($tabs as $class => $label)
            <x-filament::tabs.item tag="a" :href="$class::getNavigationUrl()" :active="$class === $current">
                {{ $label }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
</div>
