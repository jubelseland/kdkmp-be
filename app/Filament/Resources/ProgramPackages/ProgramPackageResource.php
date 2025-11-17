<?php

namespace App\Filament\Resources\ProgramPackages;

use App\Filament\Resources\ProgramPackages\Pages\CreateProgramPackage;
use App\Filament\Resources\ProgramPackages\Pages\EditProgramPackage;
use App\Filament\Resources\ProgramPackages\Pages\ListProgramPackages;
use App\Filament\Resources\ProgramPackages\Schemas\ProgramPackageForm;
use App\Filament\Resources\ProgramPackages\Tables\ProgramPackagesTable;
use App\Models\ProgramPackage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ProgramPackageResource extends Resource
{
    protected static ?string $model = ProgramPackage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Paket Tabungan';

    protected static ?string $pluralModelLabel = 'Paket Tabungan';

    protected static string | UnitEnum | null $navigationGroup = 'Program Tabungan';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Jumlah total paket tabungan yang tersedia';
    }

    public static function form(Schema $schema): Schema
    {
        return ProgramPackageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProgramPackagesTable::configure($table);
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
            'index' => ListProgramPackages::route('/'),
            'create' => CreateProgramPackage::route('/create'),
            'edit' => EditProgramPackage::route('/{record}/edit'),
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
