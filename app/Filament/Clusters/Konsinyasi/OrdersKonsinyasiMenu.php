<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Konsinyasi;

use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Support\Icons\Heroicon;

/** Urutan menu Konsinyasi: Penitip, Riwayat, Laporan. Bawaan Filament menaruh semua grup di belakang. */
trait OrdersKonsinyasiMenu
{
    /** @return array<NavigationGroup> */
    public function getCachedSubNavigation(): array
    {
        if (isset($this->cachedSubNavigation)) {
            return $this->cachedSubNavigation;
        }

        $groups = collect(parent::getCachedSubNavigation());
        $history = $groups->first(fn (NavigationGroup $group): bool => filled($group->getLabel()));
        $items = $groups->reject(fn (NavigationGroup $group): bool => $group === $history)->flatMap(fn (NavigationGroup $group): array => collect($group->getItems())->all());

        if ($history === null) {
            return $this->cachedSubNavigation;
        }

        $historySort = collect($history->getItems())->min(fn (NavigationItem $item): int => $item->getSort());
        [$before, $after] = $items->partition(fn (NavigationItem $item): bool => $item->getSort() < $historySort);

        return $this->cachedSubNavigation = array_values(array_filter([
            $before->isEmpty() ? null : NavigationGroup::make()->items($before->all()),
            $history->icon(Heroicon::OutlinedClock),
            $after->isEmpty() ? null : NavigationGroup::make()->items($after->all()),
        ]));
    }
}
