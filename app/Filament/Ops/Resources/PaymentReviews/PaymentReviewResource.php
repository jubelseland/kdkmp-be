<?php

namespace App\Filament\Ops\Resources\PaymentReviews;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Ops\Resources\PaymentReviews\Pages\ListPaymentReviews;
use App\Filament\Ops\Resources\PaymentReviews\Pages\ViewPaymentReview;
use App\Filament\Ops\Resources\PaymentReviews\Tables\PaymentReviewsTable;
use App\Filament\Resources\PaymentGatewayCallbackEvents\Schemas\PaymentGatewayCallbackEventInfolist;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Pemantauan (read-only) antrean pembayaran perlu ditinjau lintas koperasi.
 * Tindak lanjut tetap dilakukan admin koperasi karena dana masuk ke rekening koperasi.
 */
class PaymentReviewResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = PaymentGatewayCallbackEvent::class;

    protected static ?string $slug = 'payment-reviews';

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?string $navigationLabel = 'Pembayaran Perlu Ditinjau';

    protected static ?string $modelLabel = 'Pembayaran Perlu Ditinjau';

    protected static ?string $pluralModelLabel = 'Pembayaran Perlu Ditinjau';

    protected static string|UnitEnum|null $navigationGroup = 'Pembayaran VA';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return config('services.btn.va_enabled') && $user instanceof User && $user->isSuperAdmin();
    }

    public static function infolist(Schema $schema): Schema
    {
        return PaymentGatewayCallbackEventInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PaymentReviewsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereNotNull('review_status')
            ->with(['cooperative', 'session.member', 'session.payable', 'reviewer']);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::cachedNavigationBadgeCount(fn () => PaymentGatewayCallbackEvent::query()->needsReview());

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPaymentReviews::route('/'),
            'view' => ViewPaymentReview::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }
}
