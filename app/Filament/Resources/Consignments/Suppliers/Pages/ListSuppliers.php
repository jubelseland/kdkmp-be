<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Suppliers\Pages;

use App\Filament\Clusters\Konsinyasi\OrdersKonsinyasiMenu;
use App\Filament\Resources\Consignments\Suppliers\SupplierResource;
use App\Filament\Support\ConsignmentScreen;
use App\Services\Consignment\ConsignmentReportService;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;

class ListSuppliers extends ListRecords
{
    use OrdersKonsinyasiMenu;

    protected static string $resource = SupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [SupplierResource::createAction()];
    }

    /** Tugas hari ini di atas, semua penitip di bawahnya. */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.consignment.today-tasks')
                ->viewData(fn (): array => ['tasks' => app(ConsignmentReportService::class)->tasks(ConsignmentScreen::cooperativeId())]),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }
}
