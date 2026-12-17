<?php

namespace App\Filament\Resources\MemberReceivables;

use App\Filament\Resources\MemberReceivables\Pages\ListMemberReceivables;
use App\Filament\Resources\MemberReceivables\Pages\ManageCreditLimits;
use App\Filament\Resources\MemberReceivables\Pages\ManagePayrollDeductions;
use App\Filament\Resources\MemberReceivables\Pages\MemberCreditCard;
use App\Filament\Resources\MemberReceivables\Pages\ReceivableAgingReport;
use App\Filament\Resources\MemberReceivables\Pages\ViewMemberReceivable;
use App\Filament\Resources\MemberReceivables\Schemas\MemberReceivableInfolist;
use App\Filament\Resources\MemberReceivables\Tables\MemberReceivablesTable;
use App\Models\MemberReceivable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Piutang belanja kredit anggota. Tagihan hanya dibuat dari kasir, jadi tanpa halaman create/edit;
 * pengurus melihat tagihan, menerima pelunasan, mengatur limit, dan membuka kartu serta umur piutang.
 */
class MemberReceivableResource extends Resource
{
    protected static ?string $model = MemberReceivable::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Toko & Penjualan';

    protected static ?string $navigationLabel = 'Piutang Anggota';

    protected static ?string $modelLabel = 'Tagihan Kredit';

    protected static ?string $pluralModelLabel = 'Piutang Anggota';

    protected static ?string $slug = 'piutang-anggota';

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
            'limits' => ManageCreditLimits::route('/limit'),
            'aging' => ReceivableAgingReport::route('/umur-piutang'),
            'payroll' => ManagePayrollDeductions::route('/potong-gaji'),
            'card' => MemberCreditCard::route('/kartu/{member}'),
            'view' => ViewMemberReceivable::route('/{record}'),
        ];
    }
}
