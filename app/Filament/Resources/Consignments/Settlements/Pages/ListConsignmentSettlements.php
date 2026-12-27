<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Settlements\Pages;

use App\Filament\Resources\Consignments\Actions\PayConsignorAction;
use App\Filament\Resources\Consignments\Actions\PrintConsignmentAction;
use App\Filament\Resources\Consignments\Settlements\ConsignmentSettlementResource;
use App\Filament\Support\ConsignmentScreen;
use App\Models\ConsignmentSettlement;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListConsignmentSettlements extends ListRecords
{
    protected static string $resource = ConsignmentSettlementResource::class;

    protected function getHeaderActions(): array
    {
        return [PayConsignorAction::make()];
    }

    /** Dibuka otomatis begitu penitip dibayar. */
    public function printSettlementAction(): Action
    {
        return PrintConsignmentAction::make('printSettlement', 'Cetak bukti bayar', fn (array $arguments): array => ConsignmentSettlementResource::documents(
            ConsignmentSettlement::query()->where('cooperative_id', ConsignmentScreen::cooperativeId())->findOrFail($arguments['settlement'] ?? 0),
        ));
    }
}
