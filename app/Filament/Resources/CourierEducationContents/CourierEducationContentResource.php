<?php

namespace App\Filament\Resources\CourierEducationContents;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\CourierEducationContents\Pages\CreateCourierEducationContent;
use App\Filament\Resources\CourierEducationContents\Pages\EditCourierEducationContent;
use App\Filament\Resources\CourierEducationContents\Pages\ListCourierEducationContents;
use App\Filament\Resources\CourierEducationContents\Schemas\CourierEducationContentForm;
use App\Filament\Resources\CourierEducationContents\Tables\CourierEducationContentsTable;
use App\Models\CourierEducationContent;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class CourierEducationContentResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = CourierEducationContent::class;

    protected static bool $isScopedToTenant = true;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $navigationLabel = 'Pusat Edukasi Kurir';

    protected static ?string $modelLabel = 'Konten Edukasi';

    protected static ?string $pluralModelLabel = 'Pusat Edukasi Kurir';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Kurir';

    protected static ?int $navigationSort = 4;

    public static function getNavigationBadge(): ?string
    {
        // Show count of draft contents
        $tenant = filament()->getTenant();
        if (! $tenant) {
            return null;
        }

        return static::cachedNavigationBadgeCount(
            fn () => static::getModel()::where('cooperative_id', $tenant->id)
                ->where('status', CourierEducationContent::STATUS_DRAFT),
        ) ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        $tenant = filament()->getTenant();
        if (! $tenant) {
            return null;
        }
        $count = static::cachedNavigationBadgeCount(
            fn () => static::getModel()::where('cooperative_id', $tenant->id)
                ->where('status', CourierEducationContent::STATUS_DRAFT),
        );

        return $count > 0 ? "{$count} konten draft" : null;
    }

    public static function form(Schema $schema): Schema
    {
        return CourierEducationContentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CourierEducationContentsTable::configure($table);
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
            'index' => ListCourierEducationContents::route('/'),
            'create' => CreateCourierEducationContent::route('/create'),
            'edit' => EditCourierEducationContent::route('/{record}/edit'),
        ];
    }
}
