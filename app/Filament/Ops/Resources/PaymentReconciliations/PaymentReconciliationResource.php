<?php

namespace App\Filament\Ops\Resources\PaymentReconciliations;

use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Ops\Resources\PaymentReconciliations\Pages\ListPaymentReconciliations;
use App\Filament\Ops\Resources\PaymentReconciliations\Pages\ViewPaymentReconciliation;
use App\Filament\Ops\Resources\PaymentReconciliations\Schemas\PaymentReconciliationInfolist;
use App\Filament\Ops\Resources\PaymentReconciliations\Tables\PaymentReconciliationsTable;
use App\Models\PaymentGatewayReconciliation;
use App\Models\User;
use App\Services\PaymentGateway\BtnVaReconciliationService;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Hasil rekonsiliasi harian pembayaran VA BTN vs laporan bank (lintas koperasi, satu kode institusi).
 */
class PaymentReconciliationResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = PaymentGatewayReconciliation::class;

    protected static ?string $slug = 'payment-reconciliations';

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $navigationLabel = 'Rekonsiliasi VA BTN';

    protected static ?string $modelLabel = 'Rekonsiliasi VA BTN';

    protected static ?string $pluralModelLabel = 'Rekonsiliasi VA BTN';

    protected static string|UnitEnum|null $navigationGroup = 'Pembayaran VA';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return config('services.btn.va_enabled') && $user instanceof User && $user->isSuperAdmin();
    }

    public static function infolist(Schema $schema): Schema
    {
        return PaymentReconciliationInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PaymentReconciliationsTable::configure($table);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::cachedNavigationBadgeCount(
            fn () => PaymentGatewayReconciliation::query()
                ->whereIn('status', [PaymentGatewayReconciliation::STATUS_DISCREPANCY, PaymentGatewayReconciliation::STATUS_FAILED])
                ->where('reconciliation_date', '>=', now()->subDays(7)->toDateString()),
        );

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPaymentReconciliations::route('/'),
            'view' => ViewPaymentReconciliation::route('/{record}'),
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

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            PaymentGatewayReconciliation::STATUS_MATCHED => 'Cocok',
            PaymentGatewayReconciliation::STATUS_DISCREPANCY => 'Ada Selisih',
            PaymentGatewayReconciliation::STATUS_FAILED => 'Gagal',
            default => (string) $status,
        };
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            PaymentGatewayReconciliation::STATUS_MATCHED => 'success',
            PaymentGatewayReconciliation::STATUS_DISCREPANCY => 'warning',
            PaymentGatewayReconciliation::STATUS_FAILED => 'danger',
            default => 'gray',
        };
    }

    public static function issueLabel(?string $type): string
    {
        return match ($type) {
            PaymentGatewayReconciliation::ISSUE_CALLBACK_MISSING => 'Callback tidak diterima',
            PaymentGatewayReconciliation::ISSUE_UNMATCHED_BANK_PAYMENT => 'Lunas di BTN, tidak ada tagihan',
            PaymentGatewayReconciliation::ISSUE_MISSING_IN_BANK_REPORT => 'Lunas di sistem, tidak ada di BTN',
            default => (string) $type,
        };
    }

    /**
     * Jalankan rekonsiliasi untuk satu tanggal lalu beri notifikasi ringkas.
     */
    public static function runReconciliation(CarbonInterface $date, Action $action): PaymentGatewayReconciliation
    {
        $result = app(BtnVaReconciliationService::class)->reconcile($date);

        $notification = Notification::make()
            ->title('Rekonsiliasi '.$date->toDateString().': '.self::statusLabel($result->status))
            ->body("BTN {$result->bank_count} · sistem {$result->local_count} · cocok {$result->matched_count} · selisih {$result->discrepancy_count}");

        match ($result->status) {
            PaymentGatewayReconciliation::STATUS_MATCHED => $notification->success(),
            PaymentGatewayReconciliation::STATUS_FAILED => $notification->danger()->body($result->error),
            default => $notification->warning(),
        };

        $notification->send();

        return $result;
    }
}
