<?php

namespace App\Filament\Resources\Stores\RelationManagers;

use App\Filament\Resources\Orders\Actions\ApproveOrderAction;
use App\Filament\Resources\Orders\Actions\AssignCourierAction;
use App\Filament\Resources\Orders\Actions\ReassignCourierAction;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Models\OrderDetail;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return "Pesanan Toko";
    }

    public static function getTabComponent(Model $ownerRecord, string $pageClass): Tab
    {
        $totalOrders = $ownerRecord->orders()->distinct()->count();
        $pendingOrders = $ownerRecord->orders()->distinct()->where('status', 'pending')->count();
        $processedOrders = $ownerRecord->orders()->distinct()->whereIn('status', ['processed', 'on_delivery'])->count();
        $completedOrders = $ownerRecord->orders()->distinct()->whereIn('status', ['delivered', 'completed'])->count();
        $cancelledOrders = $ownerRecord->orders()->distinct()->where('status', 'cancelled')->count();

        // Calculate revenue only from items sold by this store
        $totalRevenue = OrderDetail::where('store_id', $ownerRecord->id)
            ->whereHas('order', function ($query) {
                $query->whereIn('status', ['delivered', 'completed']);
            })
            ->sum('subtotal');

        return Tab::make('Pesanan Toko')
            ->icon('heroicon-m-shopping-cart')
            ->badge($totalOrders)
            ->badgeColor(fn() => match (true) {
                $totalOrders === 0 => 'gray',
                $pendingOrders > 0 => 'warning',
                $cancelledOrders > $completedOrders => 'danger',
                default => 'success'
            })
            ->badgeTooltip(
                "Total: {$totalOrders} pesanan | " .
                    "Pending: {$pendingOrders} | " .
                    "Diproses: {$processedOrders} | " .
                    "Selesai: {$completedOrders} | " .
                    "Dibatalkan: {$cancelledOrders} | " .
                    "Revenue: Rp " . number_format($totalRevenue, 0, ',', '.')
            );
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                //
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('order_number')
            ->columns([
                TextColumn::make('order_number')
                    ->label('No. Pesanan')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('member.full_name')
                    ->label('Anggota')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('delivery_type')
                    ->label('Pengiriman')
                    ->badge()
                    ->icon(fn($state) => match ($state) {
                        'pickup' => 'heroicon-o-shopping-bag',
                        'delivery' => 'heroicon-o-truck',
                        default => null,
                    })
                    ->formatStateUsing(fn($state) => match ($state) {
                        'pickup' => 'Pickup',
                        'delivery' => 'Delivery',
                        default => $state,
                    })
                    ->color(fn($state) => match ($state) {
                        'delivery' => 'info',
                        'pickup' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('store_items')
                    ->label('Item')
                    ->state(function ($record) {
                        $storeId = $this->ownerRecord->id;
                        $items = $record->orderDetails()
                            ->where('store_id', $storeId)
                            ->get();

                        $itemCount = $items->count();
                        $totalQuantity = $items->sum('quantity');

                        return "{$itemCount} item ({$totalQuantity} pcs)";
                    })
                    ->badge()
                    ->color('primary')
                    ->icon('heroicon-o-cube'),

                TextColumn::make('store_subtotal')
                    ->label('Subtotal')
                    ->state(function ($record) {
                        $storeId = $this->ownerRecord->id;
                        $subtotal = $record->orderDetails()
                            ->where('store_id', $storeId)
                            ->sum('subtotal');

                        return 'Rp ' . number_format($subtotal, 0, ',', '.');
                    })
                    ->alignEnd()
                    ->weight('bold')
                    ->color('success'),

                // TextColumn::make('total_amount')
                //     ->label('Total Pesanan')
                //     ->formatStateUsing(fn($state) => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                //     ->sortable()
                //     ->alignEnd()
                //     ->weight('bold')
                //     ->color('gray'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn($state) => match ($state) {
                        'pending' => 'Pending',
                        'processed' => 'Diproses',
                        'on_delivery' => 'Dikirim',
                        'delivered' => 'Terkirim',
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                        default => $state,
                    })
                    ->icon(fn($state) => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'processed' => 'heroicon-o-cog-6-tooth',
                        'on_delivery' => 'heroicon-o-truck',
                        'delivered' => 'heroicon-o-home-modern',
                        'completed' => 'heroicon-o-check-badge',
                        'cancelled' => 'heroicon-o-x-circle',
                        default => null,
                    })
                    ->color(fn($state) => match ($state) {
                        'pending' => 'warning',
                        'processed' => 'primary',
                        'on_delivery' => 'purple',
                        'delivered' => 'success',
                        'completed' => 'success',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('paymentMethod.name')
                    ->label('Pembayaran')
                    ->toggleable(isToggledHiddenByDefault: false),

                TextColumn::make('order_date')
                    ->label('Tanggal Pesan')
                    ->date('d M Y')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->headerActions([
                //
            ])
            ->recordActions([
                ViewAction::make()
                    ->infolist([
                        Section::make('Detail Produk')
                            ->description('Daftar lengkap produk yang dipesan')
                            ->icon('heroicon-o-shopping-bag')
                            ->schema([
                                RepeatableEntry::make('store_order_details')
                                    ->hiddenLabel()
                                    ->state(function ($record) {
                                        $storeId = $this->ownerRecord->id;
                                        return $record->orderDetails()
                                            ->where('store_id', $storeId)
                                            ->get();
                                    })
                                    ->schema([
                                        Section::make()
                                            ->schema([
                                                Grid::make(4)
                                                    ->schema([
                                                        TextEntry::make('product_name')
                                                            ->label('Nama Produk')
                                                            ->weight('bold')
                                                            ->icon('heroicon-o-cube')
                                                            ->columnSpan(2),

                                                        TextEntry::make('quantity')
                                                            ->label('Qty')
                                                            ->numeric()
                                                            ->badge(),

                                                        TextEntry::make('unit_price')
                                                            ->label('Harga Satuan')
                                                            ->money('IDR')
                                                            ->icon('heroicon-o-currency-dollar'),
                                                    ]),

                                                Grid::make(2)
                                                    ->schema([
                                                        TextEntry::make('subtotal')
                                                            ->label('Subtotal')
                                                            ->money('IDR')
                                                            ->weight('bold')
                                                            ->color('success')
                                                            ->icon('heroicon-o-banknotes'),

                                                        TextEntry::make('notes')
                                                            ->label('Catatan')
                                                            ->placeholder('Tidak ada catatan')
                                                            ->color('gray')
                                                            ->icon('heroicon-o-document-text'),
                                                    ]),
                                            ])
                                            ->collapsible()
                                            ->compact(),
                                    ])
                                    ->columns(1)
                                    ->contained(false),
                            ])
                            ->collapsible(),
                    ])
                    ->modalHeading(fn($record) => 'Detail Pesanan ' . $record->order_number),
                ApproveOrderAction::make(),
                AssignCourierAction::make(),
                ReassignCourierAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(fn(Builder $query) => $query
                ->distinct()
                ->withoutGlobalScopes([
                    SoftDeletingScope::class,
                ]));
    }
}
