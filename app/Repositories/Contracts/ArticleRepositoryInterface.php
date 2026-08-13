<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Article;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ArticleRepositoryInterface
{
    /**
     * @param  array{
     *     category?: string|null,
     *     search?: string|null,
     *     featured?: bool,
     * }  $filters
     */
    public function paginatePublished(array $filters, int $perPage = 10): LengthAwarePaginator;

    public function findPublishedBySlug(string $slug): ?Article;
}
