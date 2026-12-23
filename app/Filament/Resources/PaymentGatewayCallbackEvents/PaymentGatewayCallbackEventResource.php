<?php

namespace App\Filament\Resources\PaymentGatewayCallbackEvents;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Resources\PaymentGatewayCallbackEvents\Pages\ListPaymentGatewayCallbackEvents;
use App\Filament\Resources\PaymentGatewayCallbackEvents\Pages\ViewPaymentGatewayCallbackEvent;
use App\Filament\Resources\PaymentGatewayCallbackEvents\Schemas\PaymentGatewayCallbackEventInfolist;
use App\Filament\Resources\PaymentGatewayCallbackEvents\Tables\PaymentGatewayCallbackEventsTable;
use App\Models\LoanPayment;
use App\Models\Order;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\ProgramTransaction;
use App\Models\SavingTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Antrean pembayaran VA BTN yang diterima bank tetapi tidak bisa di-settle otomatis
 * (callback datang setelah VA kedaluwarsa / transaksi dibatalkan, atau trxId tidak dikenal).
 */
class PaymentGatewayCallbackEventResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = PaymentGatewayCallbackEvent::class;

    protected static ?string $slug = 'payment-reviews';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?string $navigationLabel = 'Pembayaran Perlu Ditinjau';

    protected static ?string $modelLabel = 'Pembayaran Perlu Ditinjau';

    protected static ?string $pluralModelLabel = 'Pembayaran Perlu Ditinjau';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return config('services.btn.va_enabled') && parent::canAccess();
    }

    public static function infolist(Schema $schema): Schema
    {
        return PaymentGatewayCallbackEventInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PaymentGatewayCallbackEventsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereNotNull('review_status')
            ->with(['session.member', 'session.payable', 'reviewer']);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::cachedNavigationBadgeCount(fn () => static::getEloquentQuery()->needsReview());

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPaymentGatewayCallbackEvents::route('/'),
            'view' => ViewPaymentGatewayCallbackEvent::route('/{record}'),
        ];
    }

    public static function payableLabel(PaymentGatewayCallbackEvent $event): string
    {
        $payable = $event->session?->payable;

        return match (true) {
            $payable instanceof SavingTransaction => 'Simpanan · '.$payable->reference_number,
            $payable instanceof ProgramTransaction => 'Tabungan Program · '.$payable->reference_number,
            $payable instanceof LoanPayment => 'Cicilan Pinjaman · '.$payable->reference_number,
            $payable instanceof Order => 'Order · '.$payable->order_number,
            default => 'Tidak diketahui',
        };
    }

    public static function reviewStatusLabel(?string $status): string
    {
        return match ($status) {
            PaymentGatewayCallbackEvent::REVIEW_PENDING => 'Perlu Ditinjau',
            PaymentGatewayCallbackEvent::REVIEW_SETTLED => 'Di-settle',
            PaymentGatewayCallbackEvent::REVIEW_REFUNDED => 'Direfund',
            PaymentGatewayCallbackEvent::REVIEW_DISMISSED => 'Ditutup',
            default => (string) $status,
        };
    }

    public static function reviewStatusColor(?string $status): string
    {
        return match ($status) {
            PaymentGatewayCallbackEvent::REVIEW_PENDING => 'warning',
            PaymentGatewayCallbackEvent::REVIEW_SETTLED => 'success',
            PaymentGatewayCallbackEvent::REVIEW_REFUNDED => 'info',
            default => 'gray',
        };
    }
}
