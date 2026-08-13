<?php

namespace App\Filament\Resources\ProductCategories\Pages;

use App\Filament\Resources\ProductCategories\ProductCategoryResource;
use App\Services\ProductCategoryService;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateProductCategory extends CreateRecord
{
    protected static string $resource = ProductCategoryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $cooperativeId = $data['cooperative_id']
            ?? Filament::getTenant()?->id
            ?? Auth::user()?->cooperative_id;

        return app(ProductCategoryService::class)
            ->createOrRestore($data, (int) $cooperativeId)
            ->productCategory;
    }
}
