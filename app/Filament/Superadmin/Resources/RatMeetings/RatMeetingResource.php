<?php

namespace App\Filament\Superadmin\Resources\RatMeetings;

use App\Enums\RatMeetingStatus;
use App\Filament\Superadmin\Resources\RatMeetings\Pages\ListRatMeetings;
use App\Filament\Superadmin\Resources\RatMeetings\Pages\ViewRatMeeting;
use App\Filament\Superadmin\Resources\RatMeetings\Schemas\RatMeetingInfolist;
use App\Filament\Superadmin\Resources\RatMeetings\Tables\RatMeetingsTable;
use App\Models\RatMeeting;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Rapat anggota semua koperasi untuk dinas: hanya baca, tanpa langkah kirim. Rapat draf tidak ditampilkan.
 */
class RatMeetingResource extends Resource
{
    protected static ?string $model = RatMeeting::class;

    protected static ?string $slug = 'rapat-anggota';

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Rapat Anggota (RAT)';

    protected static ?string $modelLabel = 'rapat anggota';

    protected static ?string $pluralModelLabel = 'Rapat Anggota (RAT)';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Koperasi';

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && ! $user->isCooperativeUser() && $user->can('ViewAny:RatMeeting');
    }

    public static function infolist(Schema $schema): Schema
    {
        return RatMeetingInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RatMeetingsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('status', '!=', RatMeetingStatus::Draft->value)
            ->with(['cooperative.village.district'])
            ->withCount([
                'attendees',
                'attendees as present_count' => fn (Builder $query) => $query->where('status', 'present'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRatMeetings::route('/'),
            'view' => ViewRatMeeting::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
