<?php

namespace App\Filament\Resources\LoanSchedules;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\LoanSchedules\Pages\ListLoanSchedules;
use App\Filament\Resources\LoanSchedules\Schemas\LoanScheduleForm;
use App\Filament\Resources\LoanSchedules\Tables\LoanSchedulesTable;
use App\Models\LoanSchedule;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class LoanScheduleResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = LoanSchedule::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $recordTitleAttribute = 'installment_number';

    protected static ?string $navigationLabel = 'Jadwal Angsuran';

    protected static ?string $pluralModelLabel = 'Jadwal Angsuran';

    protected static string|UnitEnum|null $navigationGroup = 'Pinjaman';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        return static::cachedNavigationBadgeCount(fn () => static::getModel()::where('status', 'overdue')) ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Jadwal angsuran yang telah jatuh tempo';
    }

    public static function form(Schema $schema): Schema
    {
        return LoanScheduleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LoanSchedulesTable::configure($table);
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
            'index' => ListLoanSchedules::route('/'),
            // 'create' => CreateLoanSchedule::route('/create'),
            // 'edit' => EditLoanSchedule::route('/{record}/edit'),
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
