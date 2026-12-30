<?php

declare(strict_types=1);

namespace App\Filament\Pages\Consignment;

use App\Filament\Clusters\Konsinyasi\KonsinyasiCluster;
use App\Filament\Clusters\Konsinyasi\OrdersKonsinyasiMenu;
use App\Filament\Support\ConsignmentScreen;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentReportService;
use App\Support\ConsignmentQuantity;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/** Laporan titipan. Laporan pembayaran ada di Riwayat, Bayar Penitip, lengkap dengan saringan tanggal dan cara bayarnya. */
class ConsignmentReport extends Page implements HasTable
{
    use InteractsWithTable;
    use OrdersKonsinyasiMenu;

    public const REPORTS = ['consignors' => 'Per penitip', 'losses' => 'Hilang, rusak, dan diretur'];

    protected static ?string $cluster = KonsinyasiCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $slug = 'laporan';

    protected static ?string $navigationLabel = 'Laporan';

    protected static ?int $navigationSort = 6;

    protected static ?string $title = 'Laporan Titipan';

    protected string $view = 'filament.consignment.report';

    #[Url]
    public string $report = 'consignors';

    public static function canAccess(): bool
    {
        return ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_VIEW_REPORT);
    }

    public function showReport(string $report): void
    {
        $this->report = array_key_exists($report, self::REPORTS) ? $report : 'consignors';
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return $this->report === 'losses' ? $this->lossesTable($table) : $this->consignorsTable($table);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $service = app(ConsignmentReportService::class);

        return [
            'nearExpiry' => $service->nearExpiry(ConsignmentScreen::cooperativeId()),
            'reconciliation' => $service->reconciliation(ConsignmentScreen::cooperativeId()),
        ];
    }

    private function consignorsTable(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => app(ConsignmentReportService::class)->consignors(ConsignmentScreen::cooperativeId()))
            ->defaultSort('unpaid_amount', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Penitip')
                    ->description(fn (Supplier $record): string => $record->membershipLabel())
                    ->searchable()
                    ->sortable(),
                TextColumn::make('remaining_goods')
                    ->label('Sisa barang')
                    ->state(fn (Supplier $record): array => $record->consignedProducts
                        ->map(fn (Product $product): string => $product->name.' '.ConsignmentQuantity::format($product, $product->stock_quantity))
                        ->all())
                    ->listWithLineBreaks()
                    ->limitList(3)
                    ->expandableLimitedList()
                    ->placeholder('Habis'),
                TextColumn::make('unpaid_amount')->label('Hak belum dibayar')->money('IDR', decimalPlaces: 0)->alignEnd()->sortable(),
                TextColumn::make('payable_amount')->label('Sudah dihitung, siap dibayar')->money('IDR', decimalPlaces: 0)->weight('bold')->alignEnd()->sortable(),
                TextColumn::make('last_counted_at')->label('Hitung terakhir')->dateTime('d M Y H:i')->placeholder('Belum pernah')->sortable(),
            ])
            ->searchPlaceholder('Cari penitip')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->emptyStateHeading('Tidak ada titipan berjalan')
            ->emptyStateDescription('Tidak ada barang titipan di toko dan semua hak penitip sudah dibayar.');
    }

    private function lossesTable(Table $table): Table
    {
        $quantity = fn (string $column, string $label): TextColumn => TextColumn::make($column)
            ->label($label)
            ->formatStateUsing(fn (Product $record, $state): string => ConsignmentQuantity::format($record, (int) $state))
            ->placeholder('-')
            ->alignEnd();

        return $table
            ->query(fn (): Builder => Product::query()
                ->withTrashed()
                ->consigned()
                ->where('products.cooperative_id', ConsignmentScreen::cooperativeId())
                ->with('supplier'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Barang')
                    ->description(fn (Product $record): ?string => $record->supplier?->name)
                    ->searchable(),
                $quantity('expired_total', 'Kedaluwarsa'),
                $quantity('damaged_total', 'Rusak wajar'),
                $quantity('store_damaged_total', 'Rusak karena toko'),
                $quantity('lost_total', 'Hilang'),
                $quantity('returned_total', 'Diretur'),
                TextColumn::make('cost_total')
                    ->label('Ditanggung koperasi')
                    ->money('IDR', decimalPlaces: 0)
                    ->placeholder('-')
                    ->weight('bold')
                    ->alignEnd()
                    ->summarize(Sum::make()->label('Jumlah')->money('IDR', decimalPlaces: 0)),
            ])
            ->filters([
                Filter::make('period')
                    ->label('Tanggal')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal')->default(today()->startOfMonth()),
                        DatePicker::make('until')->label('Sampai tanggal')->default(today()),
                    ])
                    ->baseQuery(fn (Builder $query, array $data): Builder => self::withLosses($query, $data['from'] ?? null, $data['until'] ?? null)),
            ])
            ->searchPlaceholder('Cari barang')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->emptyStateHeading('Tidak ada yang hilang, rusak, atau diretur')
            ->emptyStateDescription('Ubah tanggalnya untuk melihat periode lain.');
    }

    /** Jumlahkan hasil hitung sisa dan retur per barang dalam rentang tanggal; barang tanpa kejadian tidak tampil. */
    private static function withLosses(Builder $query, ?string $from, ?string $until): Builder
    {
        $between = fn (string $column) => fn (Builder $query): Builder => $query
            ->when($from, fn (Builder $query) => $query->whereDateFrom($column, $from))
            ->when($until, fn (Builder $query) => $query->whereDateUntil($column, $until));
        $counted = fn (Builder $query): Builder => $query->whereHas('consignmentCount', $between('counted_at'));

        foreach (['expired', 'damaged', 'store_damaged', 'lost'] as $cause) {
            $query->withSum(["consignmentCountItems as {$cause}_total" => $counted], "{$cause}_quantity");
        }

        return $query
            ->withSum(['consignmentCountItems as cost_total' => $counted], 'compensation_amount')
            ->withSum(['consignmentReturns as returned_total' => $between('returned_at')], 'quantity')
            ->where(fn (Builder $query): Builder => $query
                ->whereHas('consignmentCountItems', fn (Builder $query) => $counted($query)
                    ->whereRaw('expired_quantity + damaged_quantity + store_damaged_quantity + lost_quantity > 0'))
                ->orWhereHas('consignmentReturns', $between('returned_at')));
    }
}
