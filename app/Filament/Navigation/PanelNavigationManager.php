<?php

namespace App\Filament\Navigation;

use Filament\Navigation\NavigationItem;
use Filament\Navigation\NavigationManager;

/**
 * Setelah Filament mendaftarkan menu, terapkan susunan {@see CooperativeMenu} pada panel
 * pengelola koperasi. Panel lain tidak disentuh.
 */
class PanelNavigationManager extends NavigationManager
{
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

        foreach ($this->getNavigationItems() as $item) {
            $this->applySpec($item, $specs[$item->getUrl()] ?? null);
        }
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
