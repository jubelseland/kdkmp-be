<?php

use App\Models\Article;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();

    $this->author = User::factory()->create([
        'name' => 'Penulis Artikel',
    ]);

    $this->article = Article::create([
        'author_id' => $this->author->id,
        'title' => 'Cara Mengembangkan Koperasi Digital',
        'content' => '<p>'.str_repeat('kata ', 220).'</p>',
        'category' => 'Tips Koperasi',
        'featured_image' => 'articles/featured/test.jpg',
        'views' => 5,
        'is_published' => true,
        'is_featured' => true,
        'published_at' => '2026-07-20 08:00:00',
    ]);

    Article::create([
        'author_id' => $this->author->id,
        'title' => 'Draft Tidak Tampil',
        'content' => '<p>Draft saja</p>',
        'category' => 'Edukasi',
        'views' => 0,
        'is_published' => false,
        'is_featured' => false,
        'published_at' => null,
    ]);

    Article::create([
        'author_id' => $this->author->id,
        'title' => 'Artikel Keuangan Biasa',
        'content' => '<p>Konten keuangan</p>',
        'category' => 'Keuangan',
        'views' => 1,
        'is_published' => true,
        'is_featured' => false,
        'published_at' => '2026-07-18 08:00:00',
    ]);
});

it('mengunci kontrak daftar artikel dengan meta.pagination dan links', function () {
    $response = $this->getJson('/api/articles?per_page=10');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.articles.0.title', 'Cara Mengembangkan Koperasi Digital')
        ->assertJsonPath('data.articles.0.author.name', 'Penulis Artikel')
        ->assertJsonPath('data.articles.0.is_featured', true)
        ->assertJsonPath('meta.pagination.total', 2)
        ->assertJsonStructure([
            'data' => [
                'articles' => [[
                    'id',
                    'title',
                    'slug',
                    'excerpt',
                    'category',
                    'featured_image',
                    'author' => ['id', 'name'],
                    'views',
                    'reading_time',
                    'is_featured',
                    'published_at',
                    'published_at_human',
                ]],
            ],
            'meta' => [
                'pagination' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'from',
                    'to',
                ],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.pagination')
        ->assertJsonMissingPath('data.articles.0.content');

    expect($response->json('data.articles.0.published_at'))->toEndWith('Z');
    expect($response->json('data.articles.0.slug'))->toBeString()->not->toBeEmpty();
});

it('memfilter featured dan menolak kategori tidak valid', function () {
    $this->getJson('/api/articles?featured=1')
        ->assertSuccessful()
        ->assertJsonPath('meta.pagination.total', 1)
        ->assertJsonPath('data.articles.0.category', 'Tips Koperasi');

    $this->getJson('/api/articles?category=Keuangan')
        ->assertSuccessful()
        ->assertJsonPath('meta.pagination.total', 1)
        ->assertJsonPath('data.articles.0.title', 'Artikel Keuangan Biasa');

    $this->getJson('/api/articles?category=TidakAda')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['category']]);
});

it('mengunci kontrak detail artikel, code not found, dan throttle view', function () {
    $slug = $this->article->slug;

    $first = $this->getJson('/api/articles/'.$slug);
    $first->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.slug', $slug)
        ->assertJsonPath('data.category', 'Tips Koperasi')
        ->assertJsonPath('data.views', 6)
        ->assertJsonPath('data.author.name', 'Penulis Artikel')
        ->assertJsonStructure([
            'data' => [
                'id',
                'title',
                'slug',
                'excerpt',
                'content',
                'category',
                'featured_image',
                'author' => ['id', 'name'],
                'views',
                'reading_time',
                'is_featured',
                'published_at',
                'published_at_human',
                'formatted_published_date',
            ],
        ]);

    expect($first->json('data.published_at'))->toEndWith('Z');
    expect($first->json('data.formatted_published_date'))->toBeString()->not->toBeEmpty();

    $this->getJson('/api/articles/'.$slug)
        ->assertSuccessful()
        ->assertJsonPath('data.views', 6);

    $this->getJson('/api/articles/slug-tidak-ada')
        ->assertNotFound()
        ->assertJsonPath('code', 'article.not_found');

    $this->getJson('/api/articles/draft-tidak-tampil')
        ->assertNotFound()
        ->assertJsonPath('code', 'article.not_found');
});
