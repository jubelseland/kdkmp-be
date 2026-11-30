<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\ApiDocs\ApiOperationTransformer;
use App\Support\ApiDocs\ApiResponseTypeExtension;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\ServiceProvider;

class ApiDocsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Scramble::registerExtension(ApiResponseTypeExtension::class);

        Scramble::configure()->withOperationTransformers(ApiOperationTransformer::class);
    }
}
