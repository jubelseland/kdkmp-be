<?php

namespace App\Filament\Resources\PosTransactions\Pages;

use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Filament\Resources\PosTransactions\Schemas\PosTransactionInfolist;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewPosTransaction extends ViewRecord
{
    protected static string $resource = PosTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // DeleteAction::make(),
        ];
    }

    public function getTitle(): string
    {
        return 'Detail Pesanan';
    }

    public function infolist(Schema $schema): Schema
    {
        return PosTransactionInfolist::configure($schema);
    }
}
