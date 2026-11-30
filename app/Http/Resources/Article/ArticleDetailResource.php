<?php

declare(strict_types=1);

namespace App\Http\Resources\Article;

use App\Http\Resources\ApiJsonResource;
use App\Models\Article;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

/**
 * @mixin Article
 */
class ArticleDetailResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'content' => $this->content,
            'category' => $this->category,
            'featured_image' => MediaUrl::fromKey($this->featured_image),
            'author' => $this->whenLoaded('author', fn () => $this->author ? [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ] : null),
            'views' => (int) $this->views,
            'reading_time' => $this->reading_time,
            'is_featured' => (bool) $this->is_featured,
            'published_at' => $this->published_at?->toISOString(),
            'published_at_human' => $this->published_at_human,
            'formatted_published_date' => $this->formatted_published_date,
        ];
    }
}
