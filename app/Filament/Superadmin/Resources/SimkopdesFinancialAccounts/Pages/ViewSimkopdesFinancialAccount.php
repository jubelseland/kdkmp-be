<?php

namespace App\Filament\Superadmin\Resources\SimkopdesFinancialAccounts\Pages;

use App\Filament\Superadmin\Resources\SimkopdesFinancialAccounts\SimkopdesFinancialAccountResource;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewSimkopdesFinancialAccount extends ViewRecord
{
    protected static string $resource = SimkopdesFinancialAccountResource::class;

    public function infolist(Schema $schema): Schema
    {
        return SimkopdesFinancialAccountResource::infolist($schema);
    }
}
