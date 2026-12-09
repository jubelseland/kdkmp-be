<?php

namespace App\Http\Controllers;

use App\Models\Article;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $pages = collect([
            ['route' => 'home', 'priority' => '1.0'],
            ['route' => 'layanan', 'priority' => '0.9'],
            ['route' => 'koperasi.index', 'priority' => '0.9'],
            ['route' => 'tentang', 'priority' => '0.8'],
            ['route' => 'tentang.struktur', 'priority' => '0.6'],
            ['route' => 'tentang.mars', 'priority' => '0.5'],
            ['route' => 'kontak', 'priority' => '0.8'],
            ['route' => 'news.index', 'priority' => '0.7'],
            ['route' => 'register', 'priority' => '0.8'],
        ])->map(fn (array $page) => [
            'loc' => route($page['route']),
            'lastmod' => null,
            'priority' => $page['priority'],
        ]);

        $portals = \App\Models\Cooperative::query()->where('status', 'active')->whereNotNull('slug')->limit(500)->get(['slug', 'updated_at'])
            ->map(fn ($c) => ['loc' => route('portal', $c->slug), 'lastmod' => $c->updated_at?->toAtomString(), 'priority' => '0.7']);

        $articles = Article::published()
            ->latest('published_at')
            ->limit(500)
            ->get(['slug', 'updated_at'])
            ->map(fn (Article $article) => [
                'loc' => route('news.show', $article->slug),
                'lastmod' => $article->updated_at?->toAtomString(),
                'priority' => '0.6',
            ]);

        return response()
            ->view('sitemap', ['urls' => $pages->concat($portals)->concat($articles)])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $disallow = collect([
            'admin', 'koperasi', 'ops', 'dinas', 'pimpinan', 'superadmin-umum', 'dashboard', 'settings',
            'login', 'portal-kdkmp', 'portal-umum', 'forgot-password', 'reset-password', 'media',
        ])->map(fn (string $path) => "Disallow: /{$path}")->implode("\n");

        return response("User-agent: *\n{$disallow}\n\nSitemap: ".route('sitemap')."\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
