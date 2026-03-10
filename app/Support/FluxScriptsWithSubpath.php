<?php

namespace App\Support;

class FluxScriptsWithSubpath
{
    /**
     * Render Flux script tag(s) using the app URL (including subpath) so assets load correctly when app is in a subdirectory.
     */
    public function render(array $options = []): string
    {
        $base = rtrim(config('app.url'), '/');
        $filename = config('app.debug') ? 'flux.js' : 'flux.min.js';
        $manifestPath = base_path('vendor/livewire/flux/dist/manifest.json');

        if (! file_exists($manifestPath)) {
            return app('flux')->scripts($options);
        }

        $manifest = json_decode(file_get_contents($manifestPath), true);
        $hash = $manifest['/flux.js'] ?? '';
        $src = $base.'/flux/'.$filename.'?id='.$hash;
        $nonce = isset($options['nonce']) ? ' nonce="'.e($options['nonce']).'"' : '';

        return '<script src="'.e($src).'" data-navigate-once'.$nonce.'></script>';
    }
}
