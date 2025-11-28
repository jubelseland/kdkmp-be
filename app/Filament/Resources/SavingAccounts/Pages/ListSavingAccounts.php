<?php

namespace App\Filament\Resources\SavingAccounts\Pages;

use App\Filament\Resources\SavingAccounts\SavingAccountResource;
use App\Filament\Resources\SavingAccounts\Widgets\SavingAccounts;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use App\Models\SavingAccount;
use App\Models\SavingType;

class ListSavingAccounts extends ListRecords
{
    protected static string $resource = SavingAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Rekening Simpanan')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->modalHeading('Tambah Rekening Simpanan'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            SavingAccounts::class,
        ];
    }

    public function getTabs(): array
    {
        $tabs = [
            'all' => Tab::make('Semua Rekening')
                ->icon('heroicon-m-rectangle-stack')
                ->badge(SavingAccount::query()->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn(Builder $query) => $query),
        ];

        $types = SavingType::query()->orderBy('name')->get(['id', 'name']);

        foreach ($types as $type) {
            $tabs['type_' . $type->id] = Tab::make($type->name)
                ->badge(SavingAccount::query()->where('saving_type_id', $type->id)->count())
                ->badgeColor('primary')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('saving_type_id', $type->id));
        }

        return $tabs;
    }
}
