<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\Actions\AssignCourierAction;
use App\Filament\Resources\Orders\Actions\ReassignCourierAction;
use App\Filament\Resources\Orders\Actions\RejectOrderAction;
use App\Filament\Resources\Orders\Actions\UpdateOrderStatusAction;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Schemas\OrderInfolist;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UpdateOrderStatusAction::make(),
            RejectOrderAction::make(),
            AssignCourierAction::make(),
            ReassignCourierAction::make(),
            // EditAction::make(),
            // DeleteAction::make(),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return OrderInfolist::configure($schema);
    }
}
