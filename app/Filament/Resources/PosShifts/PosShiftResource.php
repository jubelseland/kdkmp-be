<?php

namespace App\Filament\Resources\PosShifts;

use App\Filament\Resources\PosShifts\Pages\ListPosShifts;
use App\Filament\Resources\PosShifts\Pages\ViewPosShift;
use App\Filament\Resources\PosShifts\Schemas\PosShiftInfolist;
use App\Filament\Resources\PosShifts\Tables\PosShiftsTable;
use App\Models\PosShift;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Riwayat buka/tutup kasir untuk pengelola. Shift hanya dibuat dari layar kasir, jadi tanpa halaman create/edit.
 */
class PosShiftResource extends Resource
{
    protected static ?string $model = PosShift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Point of Sale';

    protected static ?string $navigationLabel = 'Shift Kasir';

    protected static ?string $modelLabel = 'Shift Kasir';

    protected static ?string $pluralModelLabel = 'Shift Kasir';

    protected static ?int $navigationSort = 3;

    public static function infolist(Schema $schema): Schema
    {
        return PosShiftInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PosShiftsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosShifts::route('/'),
            'view' => ViewPosShift::route('/{record}'),
        ];
    }
}
