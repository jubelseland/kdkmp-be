<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Settlements;

use App\Filament\Resources\Consignments\Actions\PrintConsignmentAction;
use App\Filament\Resources\Consignments\ConsignmentResource;
use App\Filament\Resources\Consignments\Settlements\Pages\ListConsignmentSettlements;
use App\Filament\Support\ConsignmentScreen;
use App\Filament\Support\RowActions;
use App\Models\ConsignmentSettlement;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentDocumentBuilder;
use App\Services\Consignment\ConsignmentSettlementService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use UnitEnum;

/** Pembayaran penitip sekaligus laporannya: saring menurut tanggal dan cara bayar, jumlahnya di baris bawah. */
class ConsignmentSettlementResource extends ConsignmentResource
{
    protected static ?string $model = ConsignmentSettlement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Riwayat';

    protected static ?string $navigationLabel = 'Bayar Penitip';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'Pembayaran Penitip';

    protected static ?string $pluralModelLabel = 'Bayar Penitip';

    protected static ?string $slug = 'bayar';

    protected static function viewPermissions(): array
    {
        return [ConsignmentAccess::PERMISSION_SETTLE, ConsignmentAccess::PERMISSION_CANCEL_SETTLEMENT, ConsignmentAccess::PERMISSION_VIEW_REPORT];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['supplier.member', 'payer', 'canceller']))
            ->defaultSort('paid_at', 'desc')
            ->columns([
                TextColumn::make('settlement_number')->label('No.')->searchable(),
                TextColumn::make('paid_at')->label('Tanggal')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('supplier.name')
                    ->label('Penitip')
                    ->description(fn (ConsignmentSettlement $record): ?string => filled($record->representative_name) ? "Diwakili {$record->representative_name}" : $record->supplier?->membershipLabel())
                    ->searchable(),
                TextColumn::make('method')
                    ->label('Cara bayar')
                    ->formatStateUsing(fn (ConsignmentSettlement $record): string => $record->methodLabel())
                    ->description(fn (ConsignmentSettlement $record): ?string => $record->reference),
                TextColumn::make('amount')
                    ->label('Dibayar')
                    ->money('IDR', decimalPlaces: 0)
                    ->weight('bold')
                    ->alignEnd()
                    ->summarize(Sum::make()
                        ->label('Jumlah, tanpa yang dibatalkan')
                        ->money('IDR', decimalPlaces: 0)
                        ->query(fn (QueryBuilder $query): QueryBuilder => $query->where('status', ConsignmentSettlement::STATUS_PAID))),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ConsignmentSettlement::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => $state === ConsignmentSettlement::STATUS_PAID ? 'success' : 'danger')
                    ->tooltip(fn (ConsignmentSettlement $record): ?string => $record->cancel_reason ? "Dibatalkan {$record->canceller?->name}: {$record->cancel_reason}" : null),
                TextColumn::make('payer.name')->label('Bendahara')->placeholder('-')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('method')->label('Cara bayar')->options(ConsignmentSettlement::methodLabels()),
                SelectFilter::make('status')->label('Status')->options(ConsignmentSettlement::statusLabels()),
                self::dateFilter('paid_at'),
            ])
            ->searchPlaceholder('Cari nomor atau penitip')
            ->emptyStateIcon('heroicon-o-banknotes')
            ->emptyStateHeading('Belum ada pembayaran')
            ->emptyStateDescription('Penitip dibayar di menu Penitip, setelah sisa barangnya dihitung.')
            ->recordActions([
                ...RowActions::make([
                    fn (): Action => PrintConsignmentAction::make('print', 'Cetak bukti bayar', fn (ConsignmentSettlement $record): array => self::documents($record)),
                    fn (): Action => Action::make('cancelSettlement')
                        ->label('Batalkan')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->visible(fn (ConsignmentSettlement $record): bool => ! $record->isCancelled() && ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_CANCEL_SETTLEMENT))
                        ->modalHeading('Batalkan pembayaran penitip')
                        ->modalDescription('Haknya kembali belum dibayar dan jurnalnya dibalik. Pastikan uangnya sudah kembali.')
                        ->modalSubmitActionLabel('Batalkan pembayaran')
                        ->modalCancelActionLabel('Kembali')
                        ->schema([Textarea::make('reason')->label('Alasan')->required()->rows(2)->maxLength(500)])
                        ->action(function (ConsignmentSettlement $record, array $data): void {
                            ConsignmentScreen::attempt('Pembayaran belum dibatalkan', fn () => app(ConsignmentSettlementService::class)->cancel($record, (string) $data['reason'], ConsignmentScreen::user()));
                            ConsignmentScreen::success('Pembayaran dibatalkan');
                        }),
                ]),
            ]);
    }

    /** @return array{reports: array<string, mixed>} */
    public static function documents(ConsignmentSettlement $settlement): array
    {
        return ['reports' => ['Cetak bukti bayar' => app(ConsignmentDocumentBuilder::class)->settlement($settlement)]];
    }

    public static function getPages(): array
    {
        return ['index' => ListConsignmentSettlements::route('/')];
    }
}
