<?php

namespace App\Filament\Resources\Stores\Pages;

use App\Filament\Resources\Stores\Concerns\NormalizesStoreCoordinatesForSave;
use App\Filament\Resources\Stores\StoreResource;
use App\Models\Store;
use App\Services\StoreService;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ListStores extends ListRecords
{
    use NormalizesStoreCoordinatesForSave;

    protected static string $resource = StoreResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Toko Baru')
                ->icon('heroicon-o-plus-circle')
                ->mutateFormDataUsing(fn (array $data): array => $this->normalizeStoreCoordinatesForSave($data))
                ->using(function (array $data): Store {
                    $cooperativeId = Filament::getTenant()?->id
                        ?? Auth::user()?->cooperative_id;

                    $result = app(StoreService::class)->createOrRestore($data, (int) $cooperativeId);

                    if ($result->restored) {
                        Notification::make()
                            ->title('Toko dipulihkan')
                            ->body("Toko \"{$result->store->name}\" pernah dihapus. Data lama telah dipulihkan.")
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Toko ditambahkan')
                            ->success()
                            ->send();
                    }

                    return $result->store;
                })
                ->successNotification(null),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua Toko')
                ->icon('heroicon-o-building-storefront')
                ->badge(Store::count())
                ->badgeColor('gray'),

            'grocery' => Tab::make('Sembako')
                ->icon('heroicon-o-shopping-bag')
                ->badge(Store::where('store_type', 'grocery')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('store_type', 'grocery')),

            'pharmacy' => Tab::make('Apotek')
                ->icon('heroicon-o-beaker')
                ->badge(Store::where('store_type', 'pharmacy')->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('store_type', 'pharmacy')),

            'general' => Tab::make('General Store')
                ->icon('heroicon-o-building-office-2')
                ->badge(Store::where('store_type', 'general')->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('store_type', 'general')),
        ];
    }
}
