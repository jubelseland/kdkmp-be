<?php

namespace App\Filament\Resources\Inventories\Pages;

use App\Filament\Resources\Inventories\InventoryResource;
use App\Filament\Resources\Products\Concerns\ReturnsToStockCard;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewInventory extends ViewRecord
{
    use ReturnsToStockCard;

    protected static string $resource = InventoryResource::class;

    protected static ?string $title = 'Detail Stok';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Kembali')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(fn (): string => $this->stockCardUrl() ?? InventoryResource::getUrl('index')),
            EditAction::make()
                ->url(fn (): string => InventoryResource::getUrl('edit', array_filter([
                    'record' => $this->getRecord(),
                    'kartu_stok' => $this->stockCardUrl() ? $this->stockCardProduct : null,
                ]))),
        ];
    }
}
