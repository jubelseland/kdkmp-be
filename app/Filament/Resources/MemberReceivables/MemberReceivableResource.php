<?php

namespace App\Filament\Resources\MemberReceivables;

use App\Filament\Clusters\PiutangAnggota\PiutangAnggotaCluster;
use App\Filament\Resources\MemberReceivables\Pages\ListMemberReceivables;
use App\Filament\Resources\MemberReceivables\Pages\MemberCreditCard;
use App\Filament\Resources\MemberReceivables\Pages\ViewMemberReceivable;
use App\Filament\Resources\MemberReceivables\Schemas\MemberReceivableInfolist;
use App\Filament\Resources\MemberReceivables\Tables\MemberReceivablesTable;
use App\Models\MemberReceivable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Tagihan belanja kredit anggota, bagian dari cluster Piutang Anggota. Tagihan hanya dibuat dari kasir, jadi tanpa
 * halaman create/edit; pengurus melihat tagihan, menerima pelunasan, dan membuka kartu piutang anggota.
 */
class MemberReceivableResource extends Resource
{
    protected static ?string $model = MemberReceivable::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $cluster = PiutangAnggotaCluster::class;

    protected static ?string $navigationLabel = 'Tagihan';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Tagihan Kredit';

    protected static ?string $pluralModelLabel = 'Tagihan Kredit';

    protected static ?string $slug = 'tagihan';

    public static function infolist(Schema $schema): Schema
    {
        return MemberReceivableInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MemberReceivablesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMemberReceivables::route('/'),
            'card' => MemberCreditCard::route('/kartu/{member}'),
            'view' => ViewMemberReceivable::route('/{record}'),
        ];
    }
}
