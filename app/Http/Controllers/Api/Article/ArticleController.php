<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Article;

use App\Exceptions\ArticleOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Article\IndexArticleRequest;
use App\Http\Resources\Article\ArticleDetailResource;
use App\Http\Resources\Article\ArticleListResource;
use App\Repositories\Contracts\ArticleRepositoryInterface;
use App\Services\ArticleService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArticleController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ArticleRepositoryInterface $articleRepository,
        private readonly ArticleService $articleService,
    ) {}

    public function index(IndexArticleRequest $request): JsonResponse
    {
        try {
            $filters = $request->filters();
            $articles = $this->articleRepository->paginatePublished($filters, $filters['per_page']);

            return $this->paginatedSuccessResponse(
                [
                    'articles' => ArticleListResource::collection($articles),
                ],
                $articles,
                'Daftar artikel berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar artikel', $e);
        }
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        try {
            $article = $this->articleService->getPublishedBySlug($slug);
            $article = $this->articleService->recordViewIfNeeded(
                $article,
                (string) $request->ip(),
                $request->userAgent(),
            );

            return $this->resourceResponse(
                new ArticleDetailResource($article),
                'Detail artikel berhasil diambil',
            );
        } catch (ArticleOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail artikel', $e);
        }
    }
}
