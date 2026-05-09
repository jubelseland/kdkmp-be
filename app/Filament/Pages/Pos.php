<?php

namespace App\Filament\Pages;

use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Models\Cooperative;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use UnitEnum;

class Pos extends Page
{
    use HasPageShield;

    protected string $view = 'filament.pages.pos';

    protected static ?string $slug = 'pos';

    protected static ?string $title = 'Halaman Kasir';

    protected static ?string $navigationLabel = 'Display Kasir';

    protected static string|UnitEnum|null $navigationGroup = 'Point of Sale';

    protected ?string $route = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && ! $user->isSuperAdmin();
    }

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-computer-desktop';
    }

    public function getTitle(): string|Htmlable
    {
        return 'Halaman Kasir';
    }

    public function mount(): void
    {
        $user = auth()->user();

        // Ambil koperasi dari user, atau tenant aktif jika memakai multi-tenancy Filament
        $cooperative = $user?->cooperative;
        if (! $cooperative) {
            $tenant = Filament::getTenant();
            if ($tenant instanceof Cooperative) {
                $cooperative = $tenant;
            }
        }

        $this->route = $cooperative?->slug;
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    public function getHeader(): ?View
    {
        return view('filament.layouts.layout', [
            // Gunakan URL resource agar konsisten dengan panel & tenancy
            'route' => PosTransactionResource::getUrl('index'),
        ]);
    }
}
