<?php

declare(strict_types=1);

namespace App\Http\Resources\Store;

use App\Http\Resources\ApiJsonResource;
use App\Models\ProductCategory;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

/**
 * @mixin ProductCategory
 */
class ProductCategoryResource extends ApiJsonResource
{
    /**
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
            'parent' => $this->whenLoaded('parent', fn () => $this->parent ? [
                'id' => $this->parent->id,
                'name' => $this->parent->name,
                'slug' => $this->parent->slug,
                'type' => $this->parent->type,
                'icon' => MediaUrl::fromKey($this->parent->icon),
            ] : null),
            'children' => $this->whenLoaded('children', fn () => $this->children
                ->where('is_active', true)
                ->map(function ($child) {
                    return [
                        'id' => $child->id,
                        'name' => $child->name,
                        'slug' => $child->slug,
                        'description' => $child->description,
                        'icon' => MediaUrl::fromKey($child->icon),
                        'type' => $child->type,
                        'display_order' => $child->display_order,
                    ];
                })),
            'children_count' => $this->when(
                isset($this->active_children_count) || $this->relationLoaded('children'),
                fn () => isset($this->active_children_count)
                    ? (int) $this->active_children_count
                    : $this->children->where('is_active', true)->count()
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
