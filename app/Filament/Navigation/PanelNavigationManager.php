<?php

namespace App\Filament\Navigation;

use App\Filament\Clusters\Pengaturan\PengaturanCluster;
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

    /** @var array<int, NavigationItem> */
    private array $hubItems = [];

    /**
     * Filament selalu menaruh menu tanpa grup di atas, jadi menu halaman kartu dan Pengaturan
     * dipasang sebagai kelompok tanpa judul: halaman kartu sebelum grup Koperasi, Pengaturan
     * paling bawah.
     *
     * @return array<NavigationGroup>
     */
    public function get(): array
    {
        $groups = parent::get();

        if ($this->hubItems !== []) {
            $groups = array_values($groups);
            $position = count($groups);

            foreach ($groups as $index => $group) {
                if ($group->getLabel() === CooperativeMenu::ADMINISTRATION_GROUP) {
                    $position = $index;
                }
            }

            array_splice($groups, $position, 0, [NavigationGroup::make()->items($this->hubItems)]);
        }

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

        $registered = array_flip([...$this->panel->getResources(), ...$this->panel->getPages(), ...$this->panel->getClusters()]);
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

        // Halaman kartu tidak tampil sendiri-sendiri di sidebar. Menu bawaan cluster Pengaturan
        // disembunyikan karena dipasang ulang di posisi paling bawah.
        $hiddenUrls = [];

        foreach ([...CooperativeHubs::cardClasses(), PengaturanCluster::class] as $class) {
            if (isset($registered[$class])) {
                $hiddenUrls[$class::getNavigationUrl()] = true;
            }
        }

        foreach ($this->getNavigationItems() as $item) {
            if (isset($hiddenUrls[$item->getUrl()])) {
                $item->visible(false);

                continue;
            }

            $this->applySpec($item, $specs[$item->getUrl()] ?? null);
        }

        $this->settingsItem = $this->makeSettingsItem();
        $this->hubItems = $this->makeHubItems();
    }

    /**
     * @return array<int, NavigationItem>
     */
    private function makeHubItems(): array
    {
        $panel = $this->panel;
        $items = [];

        foreach (CooperativeHubs::all() as $hub => $spec) {
            $cards = CooperativeHubs::availableCards($panel, $hub);

            if ($cards === []) {
                continue;
            }

            $classes = [$hub, ...array_keys($cards)];

            $items[] = NavigationItem::make($spec['label'])
                ->icon($spec['icon'])
                ->url($hub::getUrl())
                ->isActiveWhen(fn (): bool => request()->routeIs(...array_map(
                    fn (string $class): string => CooperativeHubs::routePattern($class, $panel),
                    $classes,
                )))
                // Agar pencarian menu di bawah sidebar tetap menemukan isi kartu.
                ->extraAttributes(['data-keywords' => implode(' ', array_column($cards, 'label'))]);
        }

        return $items;
    }

    private function makeSettingsItem(): ?NavigationItem
    {
        $items = CooperativeSettings::availableItems($this->panel);

        if ($items === []) {
            return null;
        }

        $classes = array_keys($items);
        $panel = $this->panel;

        return NavigationItem::make(CooperativeSettings::MENU_LABEL)
            ->icon('heroicon-o-cog-6-tooth')
            ->url(PengaturanCluster::getUrl())
            ->isActiveWhen(fn (): bool => request()->routeIs(...array_map(
                fn (string $class): string => $class::getRouteBaseName($panel).'.*',
                $classes,
            )))
            // Agar pencarian menu di bawah sidebar tetap menemukan isi pengaturan.
            ->extraAttributes(['data-keywords' => implode(' ', $items)]);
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
