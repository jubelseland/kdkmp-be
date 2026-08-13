<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ArticleOperationException;
use App\Models\Article;
use App\Repositories\Contracts\ArticleRepositoryInterface;
use Illuminate\Support\Facades\Cache;

class ArticleService
{
    public function __construct(
        private readonly ArticleRepositoryInterface $articleRepository,
    ) {}

    public function getPublishedBySlug(string $slug): Article
    {
        $article = $this->articleRepository->findPublishedBySlug($slug);

        if (! $article) {
            throw ArticleOperationException::notFound();
        }

        return $article;
    }

    public function recordViewIfNeeded(Article $article, string $ip, ?string $userAgent): Article
    {
        $fingerprint = sha1($ip.'|'.($userAgent ?? '').'|'.$article->id);
        $cacheKey = 'article_viewed_'.$fingerprint;

        if (! Cache::has($cacheKey)) {
            $article->incrementViews();
            Cache::put($cacheKey, true, now()->addDay());
        }

        return $article->fresh(['author:id,name']) ?? $article;
    }
}
