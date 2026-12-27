<?php

namespace App\Filament\Resources\Products\Pages;

use App\Exports\StockCardExport;
use App\Filament\Resources\Inventories\InventoryResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\ConsignmentQuantity;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Kartu stok: riwayat perubahan stok satu produk toko resmi. Hanya baca.
 */
class StockCard extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = ProductResource::class;

    protected string $view = 'filament.member-credit.table-page';

    protected static ?string $title = 'Kartu Stok';

    public static function canAccess(array $parameters = []): bool
    {
        $product = $parameters['record'] ?? null;

        return auth()->user()?->can('viewStockCard', $product instanceof Product ? $product : Product::class) ?? false;
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::canAccess(['record' => $this->record]), 403);
    }

    public function getTitle(): string
    {
        return 'Kartu Stok: '.$this->record->name;
    }

    public function getBreadcrumb(): string
    {
        return 'Kartu Stok';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportExcel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->action(fn () => Excel::download(
                    new StockCardExport($this->record, $this->getFilteredSortedTableQuery()),
                    'Kartu_Stok_'.str($this->record->sku ?: $this->record->id)->slug('_').'_'.now()->format('Y-m-d_His').'.xlsx',
                )),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => StockMovement::query()
                ->with('reference')
                ->where('product_id', $this->record->id)
                ->where('cooperative_id', $this->record->cooperative_id))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('occurred_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('Waktu')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (StockMovement $record): ?string => $record->purchaseDate() ? 'Tgl beli '.$record->purchaseDate() : null),
                TextColumn::make('type')
                    ->label('Jenis')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => StockMovement::TYPE_LABELS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        StockMovement::TYPE_IN, StockMovement::TYPE_RETURN, StockMovement::TYPE_CANCEL, StockMovement::TYPE_DELETE, StockMovement::TYPE_CONSIGN_IN => 'success',
                        StockMovement::TYPE_OUT, StockMovement::TYPE_POS_SALE, StockMovement::TYPE_ORDER, StockMovement::TYPE_RESTORE => 'danger',
                        StockMovement::TYPE_ADJUSTMENT, StockMovement::TYPE_CONSIGN_RETURN, StockMovement::TYPE_CONSIGN_LOSS => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('reference_number')
                    ->label('Referensi')
                    ->placeholder('-')
                    ->url(fn (StockMovement $record): ?string => $this->referenceUrl($record))
                    ->color('primary'),
                TextColumn::make('quantity_in')
                    ->label('Masuk')
                    ->state(fn (StockMovement $record): ?string => $this->quantity($record->quantityIn()))
                    ->alignEnd(),
                TextColumn::make('quantity_out')
                    ->label('Keluar')
                    ->state(fn (StockMovement $record): ?string => $this->quantity($record->quantityOut()))
                    ->alignEnd(),
                TextColumn::make('balance_after')
                    ->label('Sisa')
                    ->formatStateUsing(fn (int $state): string => $this->record->is_weighed ? ConsignmentQuantity::format($this->record, $state) : (string) $state)
                    ->alignEnd(),
                TextColumn::make('actor_name')
                    ->label('Pelaku')
                    ->placeholder('-')
                    ->description(fn (StockMovement $record): ?string => $record->note),
            ])
            ->filters([
                Filter::make('occurred_at')
                    ->label('Tanggal')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDateFrom('occurred_at', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDateUntil('occurred_at', $date))),
                SelectFilter::make('type')
                    ->label('Jenis')
                    ->options(StockMovement::TYPE_LABELS)
                    ->multiple(),
            ])
            ->paginated([25, 50, 100]);
    }

    /** Barang timbangan disimpan dalam gram, tetapi dibaca orang dalam kilogram. */
    private function quantity(int $quantity): ?string
    {
        if ($quantity === 0) {
            return null;
        }

        return $this->record->is_weighed ? ConsignmentQuantity::format($this->record, $quantity) : (string) $quantity;
    }

    private function referenceUrl(StockMovement $movement): ?string
    {
        if (! $movement->reference_id) {
            return null;
        }

        // Penanda asal, supaya tombol kembali di halaman tujuan menuju kartu stok ini lagi (ReturnsToStockCard).
        $parameters = ['record' => $movement->reference_id, 'kartu_stok' => $this->record->getKey()];

        return match ($movement->reference_type) {
            (new Inventory)->getMorphClass() => InventoryResource::getUrl('view', $parameters),
            (new PosTransaction)->getMorphClass() => PosTransactionResource::getUrl('view', $parameters),
            (new Order)->getMorphClass() => OrderResource::getUrl('view', $parameters),
            default => null,
        };
    }
}
