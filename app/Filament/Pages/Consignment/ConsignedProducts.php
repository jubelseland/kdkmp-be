<?php

declare(strict_types=1);

namespace App\Filament\Pages\Consignment;

use App\Enums\ConsignmentCategory;
use App\Filament\Clusters\TitipanAnggota\TitipanAnggotaCluster;
use App\Filament\Resources\Consignments\Actions\ConsignmentForms;
use App\Filament\Resources\Consignments\Actions\PrintConsignmentAction;
use App\Filament\Support\ConsignmentScreen;
use App\Filament\Support\RowActions;
use App\Models\Product;
use App\Models\ProductStockLayer;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentDocumentBuilder;
use App\Services\Consignment\ConsignmentProductService;
use App\Services\Consignment\ConsignmentReportService;
use App\Support\ConsignmentQuantity;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Daftar barang titipan beserta harga dan bagi hasilnya. Sengaja halaman, bukan resource: Filament hanya mengenal
 * satu resource utama per model, dan untuk Product itu menu Produk.
 */
class ConsignedProducts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $cluster = TitipanAnggotaCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $slug = 'barang';

    protected static ?string $navigationLabel = 'Barang Titipan';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Barang Titipan';

    protected string $view = 'filament.member-credit.table-page';

    public function getSubheading(): ?string
    {
        return app(ConsignmentReportService::class)->nearExpiryNotice(ConsignmentScreen::cooperativeId());
    }

    public static function canAccess(): bool
    {
        return ConsignmentScreen::allows(
            ConsignmentAccess::PERMISSION_RECEIVE,
            ConsignmentAccess::PERMISSION_MANAGE_TERMS,
            ConsignmentAccess::PERMISSION_VIEW_REPORT,
        );
    }

    /** @var array<int, CarbonImmutable|null> Dihitung sekali untuk semua baris yang tampil. */
    private array $dueDates = [];

    public function dueDate(Product $product): ?CarbonImmutable
    {
        if (! array_key_exists($product->id, $this->dueDates)) {
            $products = collect($this->getTableRecords()->all())->push($product)->unique('id');
            $dates = app(ConsignmentReportService::class)->countDueDates($products->where('stock_quantity', '>', 0));
            $this->dueDates = $products->mapWithKeys(fn (Product $row): array => [$row->id => $dates[$row->id] ?? null])->all();
        }

        return $this->dueDates[$product->id];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('registerProduct')
                ->label('Daftarkan barang')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS))
                ->modalHeading('Daftarkan barang titipan')
                ->modalDescription('Barang yang sama dari penitip lain didaftarkan sendiri-sendiri.')
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('Simpan barang')
                ->schema([
                    ConsignmentForms::consignorSelect(fn ($query) => $query->where('membership_status', 'active')),
                    Section::make('Barang')->compact()->schema(ConsignmentForms::details()),
                    Section::make('Harga')->compact()->schema(ConsignmentForms::prices(fn (Get $get): bool => (bool) $get('is_weighed'))),
                ])
                ->action(function (array $data): void {
                    $product = ConsignmentScreen::attempt('Barang belum disimpan', fn () => app(ConsignmentProductService::class)->register(
                        ConsignmentScreen::member($data['member_id']),
                        $data,
                        $data,
                        ConsignmentScreen::user(),
                    ));
                    ConsignmentScreen::success("{$product->name} terdaftar", 'Catat jumlahnya di Titip Masuk.');
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Product::query()
                ->consigned()
                ->where('products.cooperative_id', ConsignmentScreen::cooperativeId())
                ->with(['consignor', 'consignmentTerm'])
                ->select('products.*')
                ->selectSub(
                    ProductStockLayer::query()
                        ->join('consignment_receipt_items as item', 'item.id', '=', 'product_stock_layers.consignment_receipt_item_id')
                        ->whereColumn('product_stock_layers.product_id', 'products.id')
                        ->where('product_stock_layers.quantity_remaining', '>', 0)
                        ->selectRaw('MIN(item.expires_on)'),
                    'nearest_expiry',
                ))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Barang')
                    ->description(fn (Product $record): string => $record->consignment_category->label().' · '.$record->barcode)
                    ->searchable(['name', 'barcode'])
                    ->sortable(),
                TextColumn::make('consignor.full_name')
                    ->label('Penitip')
                    ->description(fn (Product $record): ?string => $record->consignor?->member_number)
                    ->searchable(['full_name', 'member_number']),
                TextColumn::make('selling_price')
                    ->label('Harga jual')
                    ->formatStateUsing(fn (Product $record): string => ConsignmentScreen::money($record->selling_price).($record->is_weighed ? '/kg' : ''))
                    ->description(fn (Product $record): ?string => $record->consignmentTerm?->describe())
                    ->alignEnd(),
                TextColumn::make('stock_quantity')
                    ->label('Sisa di catatan')
                    ->formatStateUsing(fn (Product $record): string => ConsignmentQuantity::format($record, $record->stock_quantity))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('nearest_expiry')
                    ->label('Kedaluwarsa terdekat')
                    ->date('d M Y')
                    ->placeholder('-')
                    ->color(fn (Product $record): ?string => $record->nearest_expiry !== null
                        && CarbonImmutable::parse($record->nearest_expiry)->lte(today()->addDays((int) $record->expiry_alert_days)) ? 'warning' : null)
                    ->sortable(),
                TextColumn::make('count_due')
                    ->label('Dihitung paling lambat')
                    ->state(fn (Product $record, self $livewire): ?string => $livewire->dueDate($record)?->translatedFormat('d M Y'))
                    ->placeholder('-')
                    ->color(fn (Product $record, self $livewire): ?string => $livewire->dueDate($record)?->lte(today()) ? 'danger' : null),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Dijual' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('consignment_category')->label('Jenis')->options(ConsignmentCategory::options()),
                TernaryFilter::make('is_active')->label('Status')->trueLabel('Dijual')->falseLabel('Nonaktif'),
            ])
            ->searchPlaceholder('Cari barang, barcode, atau penitip')
            ->emptyStateIcon('heroicon-o-cube')
            ->emptyStateHeading('Belum ada barang titipan')
            ->emptyStateDescription('Daftarkan barang dan harganya lebih dulu, atau langsung saat titip masuk.')
            ->recordActions([
                ...RowActions::make([
                    fn (): Action => self::pricesAction(),
                    fn (): Action => self::detailsAction(),
                    fn (): Action => PrintConsignmentAction::make('printLabel', 'Cetak label', fn (Product $record): array => [
                        'labels' => [app(ConsignmentDocumentBuilder::class)->label($record)],
                    ]),
                    fn (): Action => Action::make('priceHistory')
                        ->label('Riwayat harga')
                        ->icon(Heroicon::OutlinedClock)
                        ->color('gray')
                        ->modalHeading(fn (Product $record): string => "Riwayat harga {$record->name}")
                        ->modalContent(fn (Product $record) => view('filament.consignment.price-history', [
                            'terms' => $record->consignmentTerms()->with('changer')->limit(50)->get(),
                        ]))
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Tutup'),
                    fn (): Action => self::activeAction(),
                ]),
            ]);
    }

    private static function pricesAction(): Action
    {
        return Action::make('changePrices')
            ->label('Ubah harga')
            ->icon(Heroicon::OutlinedBanknotes)
            ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS))
            ->modalHeading(fn (Product $record): string => "Harga {$record->name}")
            ->modalDescription('Berlaku untuk barang yang belum terjual. Sepakati dulu dengan penitip.')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Simpan harga')
            ->fillForm(fn (Product $record): array => app(ConsignmentProductService::class)->currentPrices($record))
            ->schema(fn (Product $record): array => ConsignmentForms::prices(fn (): bool => $record->is_weighed))
            ->action(function (Product $record, array $data): void {
                ConsignmentScreen::attempt('Harga belum disimpan', fn () => app(ConsignmentProductService::class)->changePrices($record, $data, ConsignmentScreen::user()));
                ConsignmentScreen::success('Harga disimpan', 'Tempel label harga yang baru di rak.');
            });
    }

    private static function detailsAction(): Action
    {
        return Action::make('updateDetails')
            ->label('Ubah keterangan')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS))
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Simpan')
            ->fillForm(fn (Product $record): array => [
                ...$record->only(['name', 'barcode', 'description', 'expiry_alert_days', 'food_permit_number', 'halal_number']),
                'category' => $record->consignment_category->value,
            ])
            ->schema(ConsignmentForms::details(editing: true))
            ->action(function (Product $record, array $data): void {
                ConsignmentScreen::attempt('Keterangan belum disimpan', fn () => app(ConsignmentProductService::class)->updateDetails(
                    $record,
                    // Isian yang tidak tampil tidak ikut terkirim; nilai lamanya dipertahankan.
                    [...$record->only(['description', 'food_permit_number']), ...$data],
                    ConsignmentScreen::user(),
                ));
                ConsignmentScreen::success('Keterangan disimpan');
            });
    }

    private static function activeAction(): Action
    {
        return Action::make('toggleActive')
            ->label(fn (Product $record): string => $record->is_active ? 'Nonaktifkan' : 'Jual lagi')
            ->icon(fn (Product $record): Heroicon => $record->is_active ? Heroicon::OutlinedPause : Heroicon::OutlinedPlay)
            ->color(fn (Product $record): string => $record->is_active ? 'danger' : 'success')
            ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS))
            ->requiresConfirmation()
            ->action(function (Product $record): void {
                $active = ! $record->is_active;
                ConsignmentScreen::attempt('Status belum diubah', fn () => app(ConsignmentProductService::class)->setActive($record, $active, ConsignmentScreen::user()));
                ConsignmentScreen::success($active ? 'Barang dijual lagi' : 'Barang dinonaktifkan');
            });
    }
}
