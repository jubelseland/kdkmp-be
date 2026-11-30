<?php

namespace App\Filament\Superadmin\Resources\SimkopdesOutboxes;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Superadmin\Resources\SimkopdesOutboxes\Pages\ListSimkopdesOutboxes;
use App\Filament\Superadmin\Resources\SimkopdesOutboxes\Pages\ViewSimkopdesOutbox;
use App\Filament\Superadmin\Resources\SimkopdesOutboxes\Schemas\SimkopdesOutboxInfolist;
use App\Filament\Superadmin\Resources\SimkopdesOutboxes\Tables\SimkopdesOutboxesTable;
use App\Models\SavingTransaction;
use App\Models\SimkopdesOutbox;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class SimkopdesOutboxResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = SimkopdesOutbox::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCloudArrowDown;

    protected static ?string $navigationLabel = 'Antrian SIMKOPDES';

    protected static ?string $pluralModelLabel = 'Antrian SIMKOPDES';

    protected static ?string $modelLabel = 'Antrian SIMKOPDES';

    protected static string|UnitEnum|null $navigationGroup = 'Integrasi SIMKOPDES';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isSuperAdmin();
    }

    public static function infolist(Schema $schema): Schema
    {
        return SimkopdesOutboxInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SimkopdesOutboxesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'related' => function (MorphTo $morphTo): void {
                    $morphTo->morphWith([
                        SavingTransaction::class => ['cooperative'],
                    ]);
                },
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSimkopdesOutboxes::route('/'),
            'view' => ViewSimkopdesOutbox::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::cachedNavigationBadgeCount(fn () => SimkopdesOutbox::query()->pending());

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Antrian SIMKOPDES menunggu diproses';
    }
}
