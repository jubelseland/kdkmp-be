<?php

namespace App\Filament\Resources\ProductCategories\Pages;

use App\Filament\Resources\ProductCategories\ProductCategoryResource;
use App\Models\ProductCategory;
use App\Services\ProductCategoryService;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ListProductCategories extends ListRecords
{
    protected static string $resource = ProductCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Kategori')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Tambah Kategori')
                ->using(function (array $data): ProductCategory {
                    $cooperativeId = Filament::getTenant()?->id
                        ?? Auth::user()?->cooperative_id;

                    $result = app(ProductCategoryService::class)->createOrRestore($data, (int) $cooperativeId);

                    if ($result->restored) {
                        Notification::make()
                            ->title('Kategori dipulihkan')
                            ->body("Kategori \"{$result->productCategory->name}\" pernah dihapus. Data lama telah dipulihkan.")
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Kategori ditambahkan')
                            ->success()
                            ->send();
                    }

                    return $result->productCategory;
                })
                ->successNotification(null),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua Kategori')
                ->icon('heroicon-o-squares-2x2')
                ->badge(ProductCategory::count())
                ->badgeColor('gray'),

            'grocery' => Tab::make('Sembako')
                ->icon('heroicon-o-shopping-bag')
                ->badge(ProductCategory::where('type', 'grocery')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('type', 'grocery')),

            'pharmacy' => Tab::make('Apotek')
                ->icon('heroicon-o-beaker')
                ->badge(ProductCategory::where('type', 'pharmacy')->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('type', 'pharmacy')),

            'general' => Tab::make('General Store')
                ->icon('heroicon-o-building-storefront')
                ->badge(ProductCategory::where('type', 'general')->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('type', 'general')),
        ];
    }
}
