<?php

namespace App\Filament\Resources\LoanPayments;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\LoanPayments\Pages\CreateLoanPayment;
use App\Filament\Resources\LoanPayments\Pages\EditLoanPayment;
use App\Filament\Resources\LoanPayments\Pages\ListLoanPayments;
use App\Filament\Resources\LoanPayments\Pages\ViewLoanPayment;
use App\Filament\Resources\LoanPayments\Schemas\LoanPaymentForm;
use App\Filament\Resources\LoanPayments\Schemas\LoanPaymentInfolist;
use App\Filament\Resources\LoanPayments\Tables\LoanPaymentsTable;
use App\Models\LoanPayment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class LoanPaymentResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = LoanPayment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $recordTitleAttribute = 'reference_number';

    protected static ?string $navigationLabel = 'Pembayaran Angsuran';

    protected static ?string $pluralModelLabel = 'Pembayaran Angsuran';

    protected static string|UnitEnum|null $navigationGroup = 'Pinjaman';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        return static::cachedNavigationBadgeCount(fn () => static::getModel()::where('status', 'pending')) ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Permintaan pembayaran pinjaman menunggu persetujuan';
    }

    public static function form(Schema $schema): Schema
    {
        return LoanPaymentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LoanPaymentsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return LoanPaymentInfolist::configure($schema);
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
            'index' => ListLoanPayments::route('/'),
            'view' => ViewLoanPayment::route('/{record}'),
            // 'create' => CreateLoanPayment::route('/create'),
            // 'edit' => EditLoanPayment::route('/{record}/edit'),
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
