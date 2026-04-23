<?php

namespace App\Http\Resources\Courier;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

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
            'author' => $this->when($this->relationLoaded('author'), function () {
                return [
                    'id' => $this->author->id,
                    'name' => $this->author->name,
                ];
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
