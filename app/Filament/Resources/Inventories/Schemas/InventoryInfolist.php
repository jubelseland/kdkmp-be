<?php

namespace App\Filament\Resources\Inventories\Schemas;

use App\Models\Inventory;
use App\Models\InventoryItem;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;

/**
 * Tampilan baca dokumen stok. Satuan dan isinya diambil dari salinan di baris dokumen, bukan dari satuan produk saat ini.
 */
class InventoryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Informasi Stok')
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                    ->schema([
                        TextEntry::make('reference_number')->label('No. Referensi')->placeholder('-')->copyable(),
                        TextEntry::make('store.name')->label('Toko')->placeholder('-'),
                        TextEntry::make('type')
                            ->label('Tipe Stok')
                            ->badge()
                            ->formatStateUsing(fn (Inventory $record): string => $record->type_label)
                            ->color(fn (string $state): string => match ($state) {
                                'in' => 'success',
                                'out' => 'danger',
                                default => 'warning',
                            }),
                        TextEntry::make('source_label')->label('Sumber'),
                        TextEntry::make('payment_method_type_label')
                            ->label('Metode Pembayaran')
                            ->placeholder('-')
                            ->visible(fn (Inventory $record): bool => $record->type === 'in'),
                        TextEntry::make('purchased_at')
                            ->label('Tanggal Pembelian')
                            ->date('d M Y')
                            ->placeholder('-')
                            ->visible(fn (Inventory $record): bool => $record->type === 'in'),
                        TextEntry::make('creator.name')->label('Dibuat Oleh')->placeholder('-'),
                        TextEntry::make('created_at')->label('Dicatat Pada')->dateTime('d M Y H:i'),
                        TextEntry::make('notes')->label('Catatan')->placeholder('-')->columnSpanFull(),
                    ]),
                Section::make('Detail Produk')
                    ->schema([
                        RepeatableEntry::make('inventoryItems')
                            ->hiddenLabel()
                            ->columns(['default' => 2, 'lg' => 5])
                            ->schema([
                                TextEntry::make('product.name')
                                    ->label('Produk')
                                    ->placeholder('Produk sudah dihapus')
                                    ->weight(FontWeight::Bold),
                                TextEntry::make('stock')->label('Stok Sebelumnya')->numeric(),
                                TextEntry::make('quantity')
                                    ->label(fn (InventoryItem $record): string => $record->inventory?->type === 'adjustment' ? 'Stok Akhir' : 'Jumlah')
                                    ->formatStateUsing(fn (InventoryItem $record): string => self::quantityText($record)),
                                TextEntry::make('cost_price')
                                    ->label('Harga Pokok')
                                    ->formatStateUsing(fn (InventoryItem $record): string => self::rupiah((float) $record->cost_price)),
                                TextEntry::make('line_total')
                                    ->label('Subtotal')
                                    ->state(fn (InventoryItem $record): string => self::rupiah($record->lineTotal()))
                                    ->visible(fn (InventoryItem $record): bool => $record->inventory?->type !== 'adjustment'),
                            ]),
                        TextEntry::make('total')
                            ->label('Total Biaya')
                            ->formatStateUsing(fn (Inventory $record): string => self::rupiah((float) $record->total))
                            ->weight(FontWeight::Bold)
                            ->visible(fn (Inventory $record): bool => $record->type !== 'adjustment'),
                    ]),
            ]);
    }

    /** Mis. "5 Dus × 24 = 120 pcs", atau "120 pcs" bila dicatat dalam satuan dasar. */
    public static function quantityText(InventoryItem $item): string
    {
        $base = number_format((int) $item->quantity, 0, ',', '.').' '.($item->product?->unit ?? 'pcs');

        return $item->unit_quantity && $item->unit_conversion_factor > 1
            ? "{$item->unit_quantity} {$item->unit_label} × {$item->unit_conversion_factor} = {$base}"
            : $base;
    }

    private static function rupiah(float $value): string
    {
        return 'Rp '.number_format($value, $value == floor($value) ? 0 : 2, ',', '.');
    }
}
