<?php

namespace App\Filament\Resources\PosTransactions\RelationManagers;

use App\Models\PosTransaction;
use App\Models\Product;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Relation Manager untuk mengelola TransactionDetail pada PosTransaction.
 *
 * Menyediakan CRUD dengan validasi serta perhitungan otomatis subtotal dan profit.
 * Setelah operasi CRUD, total pada transaksi induk akan direkalkulasi agar konsisten.
 */
class TransactionDetailsRelationManager extends RelationManager
{
    /**
     * Nama relasi pada model PosTransaction.
     */
    protected static string $relationship = 'details';

    /**
     * Judul tampilan relation manager.
     */
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Detail Transaksi';
    }

    /**
     * Form konfigurasi untuk create/update detail transaksi.
     */
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('product_id')
                    ->label('Produk')
                    ->relationship('product', 'name')
                    ->searchable()
                    ->required()
                    ->reactive()
                    ->afterStateUpdated(function ($state, callable $set) {
                        if (! $state) {
                            return;
                        }
                        /** @var Product|null $product */
                        $product = Product::query()->select('id', 'sku', 'name', 'purchase_price', 'selling_price')->find($state);
                        if ($product) {
                            $set('sku', $product->sku);
                            $set('product_name', $product->name);
                            $set('unit_price', (string) $product->selling_price);
                            $set('cost_price', (string) $product->purchase_price);
                        }
                    }),

                TextInput::make('product_name')
                    ->label('Nama Produk')
                    ->readOnly()
                    ->dehydrated(true),

                TextInput::make('sku')
                    ->label('SKU')
                    ->readOnly()
                    ->dehydrated(true),

                TextInput::make('quantity')
                    ->label('Qty')
                    ->numeric()
                    ->required()
                    ->minValue(1),

                TextInput::make('unit_price')
                    ->label('Harga Satuan')
                    ->numeric()
                    ->required()
                    ->minValue(0),

                TextInput::make('cost_price')
                    ->label('Harga Beli')
                    ->numeric()
                    ->required()
                    ->minValue(0),

                TextInput::make('discount_per_item')
                    ->label('Diskon/Item')
                    ->numeric()
                    ->default('0')
                    ->minValue(0),

                Textarea::make('notes')
                    ->label('Catatan')
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Tabel tampilan detail transaksi.
     */
    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('product_name')
            ->columns([
                TextColumn::make('product.name')
                    ->label('Produk')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('sku')
                    ->label('SKU')
                    ->searchable(),
                TextColumn::make('cost_price')
                    ->label('Harga Modal')
                    ->numeric()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('unit_price')
                    ->label('Harga Jual')
                    ->numeric()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('quantity')
                    ->label('Qty')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('discount_per_item')
                    ->label('Diskon/Item')
                    ->numeric()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('subtotal')
                    ->label('Subtotal')
                    ->numeric()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('profit')
                    ->label('Profit')
                    ->numeric()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn($state) => number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Diubah')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateFormDataUsing(function (array $data): array {
                        $qty = (int) ($data['quantity'] ?? 0);
                        $unit = (float) ($data['unit_price'] ?? 0);
                        $cost = (float) ($data['cost_price'] ?? 0);
                        $disc = (float) ($data['discount_per_item'] ?? 0);

                        $lineSubtotal = max(0, ($unit - $disc)) * $qty;
                        $profit = (($unit - $disc) - $cost) * $qty;

                        $data['subtotal'] = $lineSubtotal;
                        $data['profit'] = $profit;

                        return $data;
                    })
                    ->after(function (): void {
                        $this->recalculateOwnerTotals();
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateFormDataUsing(function (array $data): array {
                        $qty = (int) ($data['quantity'] ?? 0);
                        $unit = (float) ($data['unit_price'] ?? 0);
                        $cost = (float) ($data['cost_price'] ?? 0);
                        $disc = (float) ($data['discount_per_item'] ?? 0);

                        $lineSubtotal = max(0, ($unit - $disc)) * $qty;
                        $profit = (($unit - $disc) - $cost) * $qty;

                        $data['subtotal'] = $lineSubtotal;
                        $data['profit'] = $profit;

                        return $data;
                    })
                    ->after(function (): void {
                        $this->recalculateOwnerTotals();
                    }),
                DeleteAction::make()
                    ->after(function (): void {
                        $this->recalculateOwnerTotals();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->after(function (): void {
                            $this->recalculateOwnerTotals();
                        }),
                ]),
            ]);
    }

    /**
     * Rekalkulasi subtotal, diskon, total, dan kembalian pada transaksi induk.
     */
    protected function recalculateOwnerTotals(): void
    {
        try {
            /** @var PosTransaction $transaction */
            $transaction = $this->getOwnerRecord();
            $transaction->loadMissing('details');

            $subtotal = (float) $transaction->details->sum('subtotal');

            $discountPercentage = (float) ($transaction->discount_percentage ?? 0);
            $discountAmount = $discountPercentage > 0
                ? round($subtotal * $discountPercentage / 100, 2)
                : (float) ($transaction->discount_amount ?? 0);

            $taxAmount = (float) ($transaction->tax_amount ?? 0);
            $totalAmount = max(0, $subtotal - $discountAmount + $taxAmount);

            $cashReceived = (float) ($transaction->cash_received ?? 0);
            $changeAmount = max(0, $cashReceived - $totalAmount);

            $transaction->subtotal = $subtotal;
            $transaction->discount_amount = $discountAmount;
            $transaction->total_amount = $totalAmount;
            $transaction->change_amount = $changeAmount;
            $transaction->save();
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Gagal memperbarui total transaksi')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }
}
