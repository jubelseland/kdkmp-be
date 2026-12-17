<?php

namespace App\Http\Middleware;

use App\Services\ImageCompressor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

class CompressUploadedImages
{
    public function __construct(private ImageCompressor $compressor) {}

    /**
     * Shrink uploaded photos before any controller or Livewire component stores them.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        foreach (Arr::flatten($request->allFiles()) as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $this->compressor->compress($file->getPathname());
            }
        }

        return $next($request);
    }
}
