<?php

namespace App\Filament\Resources\RatMeetings;

use App\Filament\Resources\RatMeetings\Pages\CreateRatMeeting;
use App\Filament\Resources\RatMeetings\Pages\EditRatMeeting;
use App\Filament\Resources\RatMeetings\Pages\ListRatMeetings;
use App\Filament\Resources\RatMeetings\Schemas\RatMeetingForm;
use App\Filament\Resources\RatMeetings\Tables\RatMeetingsTable;
use App\Models\RatMeeting;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class RatMeetingResource extends Resource
{
    protected static bool $isScopedToTenant = true;

    protected static ?string $model = RatMeeting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Rapat Anggota (RAT)';

    protected static ?string $modelLabel = 'Rapat Anggota';

    protected static ?string $pluralModelLabel = 'Rapat Anggota (RAT)';

    protected static string|UnitEnum|null $navigationGroup = 'Sisa Hasil Usaha';

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return RatMeetingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RatMeetingsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\AgendaItemsRelationManager::class,
            RelationManagers\AttendeesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRatMeetings::route('/'),
            'create' => CreateRatMeeting::route('/create'),
            'edit' => EditRatMeeting::route('/{record}/edit'),
        ];
    }
}
