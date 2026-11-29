<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\CooperativeHubs;
use App\Filament\Navigation\CooperativeMenu;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Halaman berisi kartu menuju halaman lain; isinya diatur di CooperativeHubs.
 */
abstract class CardHubPage extends Page
{
    protected string $view = 'filament.pages.card-hub';

    /** Menu sidebarnya dipasang oleh PanelNavigationManager. */
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        $panel = Filament::getCurrentPanel();

        return $panel !== null
            && in_array($panel->getId(), CooperativeMenu::PANELS, true)
            && CooperativeHubs::availableCards($panel, static::class) !== [];
    }

    public function getTitle(): string|Htmlable
    {
        return CooperativeHubs::all()[static::class]['label'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'cards' => CooperativeHubs::availableCards(Filament::getCurrentPanel(), static::class),
        ];
    }
}
