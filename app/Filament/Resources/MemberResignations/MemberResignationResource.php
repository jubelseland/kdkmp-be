<?php

namespace App\Filament\Resources\MemberResignations;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\MemberResignations\Pages\CreateMemberResignation;
use App\Filament\Resources\MemberResignations\Pages\EditMemberResignation;
use App\Filament\Resources\MemberResignations\Pages\ListMemberResignations;
use App\Filament\Resources\MemberResignations\Schemas\MemberResignationForm;
use App\Filament\Resources\MemberResignations\Tables\MemberResignationsTable;
use App\Models\MemberResignation;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class MemberResignationResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = MemberResignation::class;

    protected static bool $isScopedToTenant = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserMinus;

    protected static ?string $recordTitleAttribute = 'resignation_number';

    protected static ?string $navigationLabel = 'Data Pengunduran Diri';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Keanggotaan';

    protected static ?string $pluralModelLabel = 'Data Pengunduran Diri';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        return static::cachedNavigationBadgeCount(fn () => static::getModel()::where('status', 'pending')) ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Pengajuan yang menunggu persetujuan';
    }

    public static function form(Schema $schema): Schema
    {
        return MemberResignationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MemberResignationsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMemberResignations::route('/'),
            'create' => CreateMemberResignation::route('/create'),
            'edit' => EditMemberResignation::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
