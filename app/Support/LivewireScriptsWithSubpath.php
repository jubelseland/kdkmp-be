<?php

namespace App\Support;

use Livewire\Mechanisms\FrontendAssets\FrontendAssets;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;

class LivewireScriptsWithSubpath
{
    /**
     * Render Livewire's <script> tag with a corrected data-update-uri.
     *
     * forceRootUrl(APP_URL) includes the subpath in toRoute(..., false), so
     * url(getUpdateUri()) doubles it. We fix the attribute after render.
     */
    public function scripts(array $options = []): string
    {
        $output = FrontendAssets::scripts($options);

        if ($output === '') {
            return '';
        }

        return preg_replace(
            '/data-update-uri="[^"]*"/',
            'data-update-uri="' . $this->correctUpdateUri() . '"',
            $output
        ) ?? $output;
    }

    /**
     * Render window.livewireScriptConfig with a corrected uri value.
     */
    public function scriptConfig(array $options = []): string
    {
        $output = FrontendAssets::scriptConfig($options);

        if ($output === '') {
            return '';
        }

        return preg_replace(
            '/"uri":"[^"]*"/',
            '"uri":"' . addcslashes($this->correctUpdateUri(), '"\\') . '"',
            $output
        ) ?? $output;
    }

    private function correctUpdateUri(): string
    {
        return rtrim(config('app.url'), '/') . EndpointResolver::updatePath();
    }
}
