<?php

namespace App\Data;

use App\Models\ProductCategory;

readonly class ProductCategoryStoreResult
{
    public function __construct(
        public ProductCategory $productCategory,
        public bool $restored,
    ) {}
}
