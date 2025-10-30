<?php

namespace App\Filament\Exports;

use App\Models\Order;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Number;

class OrderExporter extends Exporter
{
    protected static ?string $model = Order::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('id')
                ->label('ID'),
            ExportColumn::make('cooperative.name'),
            ExportColumn::make('member.id'),
            ExportColumn::make('order_number'),
            ExportColumn::make('subtotal'),
            ExportColumn::make('discount'),
            ExportColumn::make('delivery_fee'),
            ExportColumn::make('admin_fee'),
            ExportColumn::make('total_amount'),
            ExportColumn::make('delivery_type'),
            ExportColumn::make('deliveryAddress.id'),
            ExportColumn::make('prescription_file'),
            ExportColumn::make('status'),
            ExportColumn::make('paymentMethod.name'),
            ExportColumn::make('transfer_proof'),
            ExportColumn::make('order_notes'),
            ExportColumn::make('cancellation_reason'),
            ExportColumn::make('order_date'),
            ExportColumn::make('confirmation_date'),
            ExportColumn::make('delivery_date'),
            ExportColumn::make('completed_date'),
            ExportColumn::make('processed_by'),
            ExportColumn::make('created_at'),
            ExportColumn::make('updated_at'),
            ExportColumn::make('deleted_at'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your order export has completed and ' . Number::format($export->successful_rows) . ' ' . str('row')->plural($export->successful_rows) . ' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . Number::format($failedRowsCount) . ' ' . str('row')->plural($failedRowsCount) . ' failed to export.';
        }

        return $body;
    }
}
