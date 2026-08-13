<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Article;
use App\Repositories\Contracts\ArticleRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ArticleRepository implements ArticleRepositoryInterface
{
    public function paginatePublished(array $filters, int $perPage = 10): LengthAwarePaginator
    {
        $query = Article::query()
            ->published()
            ->with('author:id,name')
            ->latest('published_at');

        if (! empty($filters['category'])) {
            $query->byCategory($filters['category']);
        }

        if (! empty($filters['featured'])) {
            $query->featured();
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%");
            });
        }

        return $query->paginate($perPage);
    }

    public function findPublishedBySlug(string $slug): ?Article
    {
        return Article::query()
            ->where('slug', $slug)
            ->published()
            ->with('author:id,name')
            ->first();
    }
}
