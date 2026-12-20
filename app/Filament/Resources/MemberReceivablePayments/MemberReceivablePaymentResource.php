<?php

namespace App\Filament\Resources\MemberReceivablePayments;

use App\Filament\Clusters\PiutangAnggota\PiutangAnggotaCluster;
use App\Filament\Resources\MemberReceivablePayments\Pages\ListMemberReceivablePayments;
use App\Filament\Resources\MemberReceivablePayments\Tables\MemberReceivablePaymentsTable;
use App\Models\MemberReceivablePayment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Pelunasan belanja kredit anggota dan pengembalian kelebihan bayar. Hanya dibuat lewat aksi
 * Terima pelunasan atau retur; tidak bisa diubah atau dihapus, hanya dibatalkan.
 */
class MemberReceivablePaymentResource extends Resource
{
    protected static ?string $model = MemberReceivablePayment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $cluster = PiutangAnggotaCluster::class;

    protected static ?string $navigationLabel = 'Pelunasan';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Pelunasan Kredit';

    protected static ?string $pluralModelLabel = 'Pelunasan Kredit';

    protected static ?string $slug = 'pelunasan';

    public static function table(Table $table): Table
    {
        return MemberReceivablePaymentsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMemberReceivablePayments::route('/'),
        ];
    }
}
