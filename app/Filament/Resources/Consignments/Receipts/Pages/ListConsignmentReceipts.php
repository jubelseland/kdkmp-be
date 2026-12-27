<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Receipts\Pages;

use App\Filament\Resources\Consignments\Actions\PrintConsignmentAction;
use App\Filament\Resources\Consignments\Actions\ReceiveGoodsAction;
use App\Filament\Resources\Consignments\Receipts\ConsignmentReceiptResource;
use App\Filament\Support\ConsignmentScreen;
use App\Models\ConsignmentReceipt;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListConsignmentReceipts extends ListRecords
{
    protected static string $resource = ConsignmentReceiptResource::class;

    protected function getHeaderActions(): array
    {
        return [ReceiveGoodsAction::make()];
    }

    /** Dibuka otomatis begitu titipan disimpan. */
    public function printReceiptAction(): Action
    {
        return PrintConsignmentAction::make('printReceipt', 'Cetak nota dan label', fn (array $arguments): array => ConsignmentReceiptResource::documents(
            ConsignmentReceipt::query()->where('cooperative_id', ConsignmentScreen::cooperativeId())->findOrFail($arguments['receipt'] ?? 0),
        ));
    }
}
