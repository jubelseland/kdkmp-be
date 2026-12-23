<?php

namespace App\Http\Controllers;

use App\Models\Article;
use Illuminate\Http\Request;

class NewsController extends Controller
{
    /**
     * Display a listing of news/articles.
     */
    public function index(Request $request)
    {
        // Get articles from database
        $query = Article::published()
            ->with('author:id,name')
            ->latest('published_at');

        // Filter by category
        if ($category = $request->get('category')) {
            if ($category !== 'all') {
                $query->byCategory($category);
            }
        }

        // Search
        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%");
            });
        }

        // Paginate
        $articles = $query->paginate(6);

        // Transform for view compatibility
        $articles->getCollection()->transform(function ($article) {
            return [
                'image' => $article->featured_image_url ?? asset('assets/images/pengukuhan-penyerahan-panji.webp'),
                'date' => $article->published_at?->format('Y-m-d'),
                'date_display' => $article->formatted_published_date,
                'category' => $article->category,
                'title' => $article->title,
                'excerpt' => $article->excerpt,
                'author_name' => $article->author->name,
                'author_role' => 'Penulis',
                'views' => $article->views,
                'link' => route('news.show', $article->slug),
            ];
        });

        $categories = Article::published()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');

        return view('pages.news.index', compact('articles', 'categories'));
    }

    /**
     * Display the specified article.
     */
    public function show(Request $request, string $slug)
    {
        $article = Article::where('slug', $slug)
            ->published()
            ->with('author')
            ->firstOrFail();

        // Increment views maksimal sekali per hari per artikel per browser
        $sessionKey = 'viewed_articles';
        $viewed = $request->session()->get($sessionKey, []);

        $now = now();
        $lastViewedAt = $viewed[$article->id] ?? null;

        if (! $lastViewedAt || $now->diffInHours($lastViewedAt) >= 24) {
            $article->incrementViews();
            $viewed[$article->id] = $now;
            $request->session()->put($sessionKey, $viewed);
        }

        // Get related articles (same category, exclude current)
        $relatedArticles = Article::published()
            ->with('author:id,name')
            ->where('category', $article->category)
            ->where('id', '!=', $article->id)
            ->latest('published_at')
            ->limit(3)
            ->get();

        // Kategori sepi: lengkapi dengan berita terbaru lain agar blok "berita lainnya" tidak kosong.
        if ($relatedArticles->count() < 3) {
            $relatedArticles = $relatedArticles->concat(
                Article::published()
                    ->with('author:id,name')
                    ->where('id', '!=', $article->id)
                    ->whereNotIn('id', $relatedArticles->pluck('id'))
                    ->latest('published_at')
                    ->limit(3 - $relatedArticles->count())
                    ->get()
            );
        }

        $relatedArticles = $relatedArticles->map(function ($related) {
                return [
                    'image' => $related->featured_image_url ?? asset('assets/images/pengukuhan-penyerahan-panji.webp'),
                    'date' => $related->published_at?->format('Y-m-d'),
                    'date_display' => $related->formatted_published_date,
                    'category' => $related->category,
                    'title' => $related->title,
                    'excerpt' => $related->excerpt,
                    'author_name' => $related->author->name,
                    'views' => $related->views,
                    'link' => route('news.show', $related->slug),
                ];
            });

        return view('pages.news.show', compact('article', 'relatedArticles'));
    }
}
