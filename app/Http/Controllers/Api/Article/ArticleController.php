<?php

namespace App\Http\Controllers\Api\Article;

use App\Http\Controllers\Controller;
use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArticleController extends Controller
{
    /**
     * Get list of published articles (using Resource)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $perPage = $request->get('per_page', 10);
            $category = $request->get('category');
            $search = $request->get('search');
            $featured = $request->get('featured', false);

            // Artikel sekarang bersifat global (tidak dibatasi cooperative_id)
            $query = Article::published()
                ->with('author:id,name')
                ->latest('published_at');

            // Filter by category
            if ($category) {
                $query->byCategory($category);
            }

            // Filter featured
            if ($featured) {
                $query->featured();
            }

            // Search
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                        ->orWhere('content', 'like', "%{$search}%");
                });
            }

            $articles = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'message' => 'Daftar artikel berhasil diambil',
                'data' => $articles->map(function ($article) {
                    return [
                        'id' => $article->id,
                        'title' => $article->title,
                        'slug' => $article->slug,
                        'excerpt' => $article->excerpt,
                        'category' => $article->category,
                        'featured_image' => $article->featured_image ? url('storage/' . $article->featured_image) : null,
                        'author' => [
                            'id' => $article->author->id,
                            'name' => $article->author->name,
                        ],
                        'views' => $article->views,
                        'reading_time' => $article->reading_time,
                        'is_featured' => $article->is_featured,
                        'published_at' => $article->published_at?->toISOString(),
                        'published_at_human' => $article->published_at_human,
                    ];
                }),
                'meta' => [
                    'current_page' => $articles->currentPage(),
                    'last_page' => $articles->lastPage(),
                    'per_page' => $articles->perPage(),
                    'total' => $articles->total(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil daftar artikel',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get article detail by slug (using Resource)
     *
     * @param Request $request
     * @param string $slug
     * @return JsonResponse
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        try {
            // Artikel sekarang bersifat global (tidak dibatasi cooperative_id)
            $article = Article::where('slug', $slug)
                ->published()
                ->with('author:id,name')
                ->first();

            if (!$article) {
                return response()->json([
                    'success' => false,
                    'message' => 'Artikel tidak ditemukan',
                ], 404);
            }

            // Increment views dengan throttle sederhana berbasis IP & user-agent (maksimal sekali per hari)
            $fingerprint = sha1($request->ip() . '|' . $request->userAgent() . '|' . $article->id);
            $cacheKey = 'article_viewed_' . $fingerprint;

            if (!cache()->has($cacheKey)) {
                $article->incrementViews();
                // Tandai sebagai sudah dihitung selama 1 hari
                cache()->put($cacheKey, true, now()->addDay());
            }

            return response()->json([
                'success' => true,
                'message' => 'Detail artikel berhasil diambil',
                'data' => [
                    'id' => $article->id,
                    'title' => $article->title,
                    'slug' => $article->slug,
                    'excerpt' => $article->excerpt,
                    'content' => $article->content,
                    'category' => $article->category,
                    'featured_image' => $article->featured_image ? url('storage/' . $article->featured_image) : null,
                    'author' => [
                        'id' => $article->author->id,
                        'name' => $article->author->name,
                    ],
                    'views' => $article->views,
                    'reading_time' => $article->reading_time,
                    'is_featured' => $article->is_featured,
                    'published_at' => $article->published_at?->toISOString(),
                    'published_at_human' => $article->published_at_human,
                    'formatted_published_date' => $article->formatted_published_date,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil detail artikel',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
