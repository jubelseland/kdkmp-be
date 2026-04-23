<?php

namespace App\Http\Resources\Store;

use App\Http\Resources\ApiJsonResource;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

class ProductCategoryResource extends ApiJsonResource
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
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'icon' => MediaUrl::fromKey($this->icon),
            'type' => $this->type,
            'is_active' => $this->is_active,
            'display_order' => $this->display_order,
            'parent_id' => $this->parent_id,

            // Include parent if loaded
            'parent' => $this->when($this->relationLoaded('parent') && $this->parent, function () {
                return [
                    'id' => $this->parent->id,
                    'name' => $this->parent->name,
                    'slug' => $this->parent->slug,
                    'type' => $this->parent->type,
                    'icon' => MediaUrl::fromKey($this->parent->icon),
                ];
            }),

            // Include children if loaded
            'children' => $this->when($this->relationLoaded('children'), function () {
                return $this->children->where('is_active', true)->map(function ($child) {
                    return [
                        'id' => $child->id,
                        'name' => $child->name,
                        'slug' => $child->slug,
                        'description' => $child->description,
                        'icon' => MediaUrl::fromKey($child->icon),
                        'type' => $child->type,
                        'display_order' => $child->display_order,
                    ];
                });
            }),

            // Children count (always available)
            'children_count' => $this->when(! $this->relationLoaded('children'), function () {
                return $this->children()->where('is_active', true)->count();
            }),

            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }
}
