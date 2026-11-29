<?php

namespace App\Filament\Pages;

use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\SafePermission;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Facades\Filament;
use Filament\Livewire\Concerns\HasUserMenu;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class Pos extends Page
{
    use HasPageShield;

    // Dibutuhkan menu pengguna di bar atas kasir, yang tidak memakai topbar panel.
    use HasUserMenu;

    public const SHIELD_PERMISSION = 'View:Pos';

    protected string $view = 'filament.pages.pos';

    protected static ?string $slug = 'pos';

    protected static ?string $title = 'Halaman Kasir';

    protected static ?string $navigationLabel = 'Display Kasir';

    protected static string|UnitEnum|null $navigationGroup = 'Point of Sale';

    protected ?string $route = null;

    /**
     * Shield mendaftarkan permission halaman; akses eksplisit lewat View:Pos
     * agar tidak jatuh ke parent::canAccess() saat registry page belum siap.
     */
    public static function canAccess(): bool
    {
        $user = Auth::user();

        if (! $user instanceof User || $user->isOps()) {
            return false;
        }

        return SafePermission::userCanAny($user, [self::SHIELD_PERMISSION]);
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
        abort_unless(static::canAccess(), 403);

        $user = Auth::user();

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
            'route' => PosTransactionResource::getUrl('index'),
        ]);
    }
}
