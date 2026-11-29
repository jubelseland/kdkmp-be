<?php

namespace App\Filament\Navigation;

use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Navigation\NavigationManager;

/**
 * Setelah Filament mendaftarkan menu, terapkan susunan {@see CooperativeMenu} dan
 * {@see CooperativeSettings} pada panel pengelola koperasi. Panel lain tidak disentuh.
 */
class PanelNavigationManager extends NavigationManager
{
    private ?NavigationItem $settingsItem = null;

    /**
     * Menu Pengaturan diletakkan paling bawah. Filament selalu menaruh menu tanpa grup di
     * atas, jadi dipasang sebagai kelompok tanpa judul setelah semua grup.
     *
     * @return array<NavigationGroup>
     */
    public function get(): array
    {
        $groups = parent::get();

        if ($this->settingsItem !== null) {
            $groups[] = NavigationGroup::make()->items([$this->settingsItem]);
        }

        return $groups;
    }

    public function mountNavigation(): void
    {
        parent::mountNavigation();

        if (! in_array($this->panel->getId(), CooperativeMenu::PANELS, true)) {
            return;
        }

        $registered = array_flip([...$this->panel->getResources(), ...$this->panel->getPages()]);
        $specs = [];

        foreach (CooperativeMenu::pinned() as $class => $spec) {
            if (isset($registered[$class])) {
                $specs[$class::getNavigationUrl()] = [...$spec, 'group' => null];
            }
        }

        $sort = 0;

        foreach (CooperativeMenu::items() as $group => $items) {
            foreach ($items as $class => $label) {
                $sort++;

                if (isset($registered[$class])) {
                    $specs[$class::getNavigationUrl()] = ['label' => $label, 'group' => $group, 'sort' => $sort];
                }
            }
        }

        $settingsUrls = [];

        foreach (CooperativeSettings::classes() as $class) {
            if (isset($registered[$class])) {
                $settingsUrls[$class::getNavigationUrl()] = true;
            }
        }

        foreach ($this->getNavigationItems() as $item) {
            if (isset($settingsUrls[$item->getUrl()])) {
                $item->visible(false);

                continue;
            }

            $this->applySpec($item, $specs[$item->getUrl()] ?? null);
        }

        $this->settingsItem = $this->makeSettingsItem();
    }

    private function makeSettingsItem(): ?NavigationItem
    {
        $tabs = CooperativeSettings::availableTabs($this->panel);

        if ($tabs === []) {
            return null;
        }

        $classes = array_keys($tabs);
        $panel = $this->panel;

        return NavigationItem::make(CooperativeSettings::MENU_LABEL)
            ->icon('heroicon-o-cog-6-tooth')
            ->url($classes[0]::getNavigationUrl())
            ->isActiveWhen(fn (): bool => request()->routeIs(...array_map(
                fn (string $class): string => $class::getRouteBaseName($panel).'.*',
                $classes,
            )))
            // Agar pencarian menu di bawah sidebar tetap menemukan isi tab.
            ->extraAttributes(['data-keywords' => implode(' ', $tabs)]);
    }

    /**
     * @param  array{label: string, group: ?string, sort: int}|null  $spec
     */
    private function applySpec(NavigationItem $item, ?array $spec): void
    {
        if ($spec === null) {
            return;
        }

        $item->label($spec['label'])
            ->group($spec['group'])
            ->sort($spec['sort']);

        // Filament melarang grup dan menu di dalamnya sama-sama berikon.
        if ($spec['group'] !== null) {
            $item->icon(null)->activeIcon(null);
        }
    }
}
