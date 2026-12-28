<?php

namespace App\Providers;

use App\Support\Brand;
use Illuminate\Support\ServiceProvider;
use Livewire\Volt\Volt;

class VoltServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $paths = [
            config('livewire.view_path', resource_path('views/livewire')),
            resource_path('views/pages'),
        ];

        // Volt memakai berkas pertama yang ditemukan, jadi folder brand harus di depan.
        if (($brandPath = Brand::viewPath()) !== null) {
            $paths = [$brandPath.'/livewire', $brandPath.'/pages', ...$paths];
        }

        Volt::mount(array_values(array_filter($paths, is_dir(...))));
    }
}
