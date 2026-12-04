<?php

namespace App\Filament\Resources\CourierEducationContents;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Concerns\HiddenFromCooperativePanels;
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
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CourierEducationContentResource extends Resource
{
    use CachesNavigationBadgeCount;
    use HiddenFromCooperativePanels;

    protected static ?string $model = CourierEducationContent::class;

    // Konten edukasi bersifat global: dikelola pembina di panel dinas, berlaku untuk semua kurir.
    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $navigationLabel = 'Pusat Edukasi Kurir';

    protected static ?string $modelLabel = 'Konten Edukasi';

    protected static ?string $pluralModelLabel = 'Pusat Edukasi Kurir';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Koperasi';

    protected static ?int $navigationSort = 6;

    public static function getNavigationBadge(): ?string
    {
        return static::cachedNavigationBadgeCount(static::draftContentsQuery(...)) ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        $count = static::cachedNavigationBadgeCount(static::draftContentsQuery(...));

        return $count > 0 ? "{$count} konten draft" : null;
    }

    /**
     * @return Builder<CourierEducationContent>
     */
    protected static function draftContentsQuery(): Builder
    {
        return CourierEducationContent::query()->where('status', CourierEducationContent::STATUS_DRAFT);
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
