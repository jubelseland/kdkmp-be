<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Receipts;

use App\Filament\Resources\Consignments\Actions\PrintConsignmentAction;
use App\Filament\Resources\Consignments\ConsignmentResource;
use App\Filament\Resources\Consignments\Receipts\Pages\ListConsignmentReceipts;
use App\Filament\Support\ConsignmentScreen;
use App\Filament\Support\RowActions;
use App\Models\ConsignmentReceipt;
use App\Models\ConsignmentReceiptItem;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentDocumentBuilder;
use App\Services\Consignment\ConsignmentReceivingService;
use App\Support\ConsignmentQuantity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Riwayat titip masuk: cetak ulang dan batalkan nota. Barang diterima di halaman penitip. */
class ConsignmentReceiptResource extends ConsignmentResource
{
    protected static ?string $model = ConsignmentReceipt::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'Riwayat';

    protected static ?string $navigationLabel = 'Titip Masuk';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Titip Masuk';

    protected static ?string $pluralModelLabel = 'Titip Masuk';

    protected static ?string $slug = 'titip-masuk';

    protected static function viewPermissions(): array
    {
        return [ConsignmentAccess::PERMISSION_RECEIVE, ConsignmentAccess::PERMISSION_VIEW_REPORT];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['supplier.member', 'items.product', 'receiver']))
            ->defaultSort('received_at', 'desc')
            ->columns([
                TextColumn::make('receipt_number')->label('No.')->searchable(),
                TextColumn::make('received_at')->label('Tanggal')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('supplier.name')
                    ->label('Penitip')
                    ->description(fn (ConsignmentReceipt $record): ?string => $record->supplier?->membershipLabel())
                    ->searchable(),
                TextColumn::make('goods')
                    ->label('Barang')
                    ->state(fn (ConsignmentReceipt $record): array => $record->items->map(fn (ConsignmentReceiptItem $item): string => $item->product->name
                        .' '.ConsignmentQuantity::format($item->product, $item->quantity)
                        .($item->expires_on ? ' · s.d. '.$item->expires_on->format('d/m/Y') : ''))->all())
                    ->listWithLineBreaks()
                    ->limitList(3)
                    ->expandableLimitedList(),
                TextColumn::make('cancelled_at')
                    ->label('Status')
                    ->state(fn (ConsignmentReceipt $record): string => $record->isCancelled() ? 'Dibatalkan' : 'Diterima')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Dibatalkan' ? 'danger' : 'success')
                    ->tooltip(fn (ConsignmentReceipt $record): ?string => $record->cancel_reason),
                TextColumn::make('receiver.name')->label('Petugas')->placeholder('-')->toggleable(),
            ])
            ->filters([self::dateFilter('received_at')])
            ->searchPlaceholder('Cari nomor nota atau penitip')
            ->emptyStateIcon('heroicon-o-inbox-arrow-down')
            ->emptyStateHeading('Belum ada titip masuk')
            ->emptyStateDescription('Notanya muncul di sini setelah titipan disimpan di menu Penitip.')
            ->recordActions([
                ...RowActions::make([
                    fn (): Action => PrintConsignmentAction::make('print', 'Cetak nota dan label', fn (ConsignmentReceipt $record): array => self::documents($record)),
                    fn (): Action => Action::make('cancelReceipt')
                        ->label('Batalkan')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->visible(fn (ConsignmentReceipt $record): bool => ! $record->isCancelled() && ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_RECEIVE))
                        ->modalHeading('Batalkan titip masuk')
                        ->modalDescription('Untuk nota yang salah dicatat. Hanya bisa selama barangnya belum terjual dan belum dihitung.')
                        ->modalSubmitActionLabel('Batalkan nota')
                        ->modalCancelActionLabel('Kembali')
                        ->schema([Textarea::make('reason')->label('Alasan')->required()->rows(2)->maxLength(500)])
                        ->action(function (ConsignmentReceipt $record, array $data): void {
                            ConsignmentScreen::attempt('Nota belum dibatalkan', fn () => app(ConsignmentReceivingService::class)->cancel($record, (string) $data['reason'], ConsignmentScreen::user()));
                            ConsignmentScreen::success('Nota dibatalkan');
                        }),
                ]),
            ]);
    }

    /** @return array{reports: array<string, mixed>, labels: list<array<string, mixed>>} */
    public static function documents(ConsignmentReceipt $receipt): array
    {
        $builder = app(ConsignmentDocumentBuilder::class);

        return [
            'reports' => ['Cetak nota titip (2 lembar)' => $builder->receipt($receipt)],
            'labels' => $receipt->isCancelled() ? [] : $builder->labels($receipt),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListConsignmentReceipts::route('/')];
    }
}
