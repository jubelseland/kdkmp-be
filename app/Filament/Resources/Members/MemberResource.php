<?php

namespace App\Filament\Resources\Members;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\Members\Pages\CreateMember;
use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Filament\Resources\Members\Pages\ViewMember;
use App\Filament\Resources\Members\RelationManagers\AddressesRelationManager;
use App\Filament\Resources\Members\RelationManagers\MemberBankAccountsRelationManager;
use App\Filament\Resources\Members\RelationManagers\MemberDocumentsRelationManager;
use App\Filament\Resources\Members\Schemas\MemberForm;
use App\Filament\Resources\Members\Schemas\MemberInfolist;
use App\Filament\Resources\Members\Tables\MembersTable;
use App\Models\Member;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class MemberResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = Member::class;

    protected static bool $isScopedToTenant = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $recordTitleAttribute = 'full_name';

    protected static ?string $navigationLabel = 'Data Anggota';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Keanggotaan';

    protected static ?string $pluralModelLabel = 'Data Anggota';

    public static function getNavigationBadge(): ?string
    {
        // Hanya tampilkan jumlah anggota yang status_nya 'pending' (menunggu verifikasi)
        return static::cachedNavigationBadgeCount(fn () => static::getModel()::where('membership_status', 'pending')) ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Anggota yang menunggu verifikasi';
    }

    public static function form(Schema $schema): Schema
    {
        return MemberForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return MemberInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MembersTable::configure($table);
    }

    public static function getRelations(): array
    {
        // Tab halaman Ubah dan Lihat, setelah tab Data Anggota.
        return [
            MemberDocumentsRelationManager::class,
            MemberBankAccountsRelationManager::class,
            AddressesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembers::route('/'),
            'create' => CreateMember::route('/create'),
            'view' => ViewMember::route('/{record}'),
            'edit' => EditMember::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
