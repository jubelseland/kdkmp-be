<?php

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use App\Models\CourierEducationContent;
use Illuminate\Http\Request;

/**
 * @mixin CourierEducationContent
 */
class CourierEducationContentResource extends ApiJsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'content' => $this->content,
            'slug' => $this->slug,
            'status' => $this->status,
            'published_at' => $this->published_at?->toISOString(),
            'author' => $this->whenLoaded('author', fn () => $this->author ? [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
