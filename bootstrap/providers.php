<?php

use App\Providers\ApiDocsServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\KoperasiPanelProvider;
use App\Providers\Filament\OpsPanelProvider;
use App\Providers\Filament\PimpinanPanelProvider;
use App\Providers\Filament\SuperadminPanelProvider;
use App\Providers\Filament\SuperadminUmumPanelProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\RepositoryServiceProvider;
use App\Providers\S3LivewireServiceProvider;
use App\Providers\VoltServiceProvider;

return [
    AppServiceProvider::class,
    ApiDocsServiceProvider::class,
    AdminPanelProvider::class,
    KoperasiPanelProvider::class,
    OpsPanelProvider::class,
    PimpinanPanelProvider::class,
    SuperadminPanelProvider::class,
    SuperadminUmumPanelProvider::class,
    FortifyServiceProvider::class,
    RepositoryServiceProvider::class,
    S3LivewireServiceProvider::class,
    VoltServiceProvider::class,
];
