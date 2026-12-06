<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Article extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'author_id',
        'title',
        'slug',
        'content',
        'category',
        'featured_image',
        'views',
        'is_published',
        'is_featured',
        'published_at',
    ];

    protected $casts = [
        'views' => 'integer',
        'is_published' => 'boolean',
        'is_featured' => 'boolean',
        'published_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function (Article $article) {
            // Selalu generate slug unik saat create
            $article->slug = static::generateUniqueSlug($article->title);
        });

        static::updating(function (Article $article) {
            // Jika judul berubah, update slug menjadi unik lagi
            if ($article->isDirty('title')) {
                $article->slug = static::generateUniqueSlug($article->title, $article->id);
            }
        });
    }

    /**
     * Generate slug unik berdasarkan judul.
     */
    protected static function generateUniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($title) ?: 'artikel';
        $slug = $baseSlug;
        $counter = 2;

        while (static::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $baseSlug.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * Get the author (user) that owns the article.
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Scope a query to only include published articles.
     */
    public function scopePublished($query)
    {
        return $query->where('is_published', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * Scope a query to only include featured articles.
     */
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope a query to filter by category.
     */
    public function scopeByCategory($query, $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Increment the views count.
     */
    public function incrementViews()
    {
        $this->increment('views');
    }

    /**
     * URL routed through the app's /media proxy (avoids exposing MinIO's internal endpoint to browsers).
     */
    public function getFeaturedImageUrlAttribute(): ?string
    {
        return $this->featured_image
            ? Storage::disk('s3-proxy')->url($this->featured_image)
            : null;
    }

    /**
     * Get the estimated reading time in minutes.
     */
    public function getReadingTimeAttribute()
    {
        $wordCount = str_word_count(strip_tags($this->content));
        $minutes = ceil($wordCount / 200); // Average reading speed: 200 words per minute

        return $minutes;
    }

    /**
     * Get a generated excerpt from the content.
     */
    public function getExcerptAttribute(): string
    {
        // Spasi ditambahkan sebelum tiap tag agar judul dan paragraf tidak menempel.
        $text = preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $this->content ?? '')));

        return (string) str(trim($text))->limit(200);
    }

    /**
     * Get the formatted published date.
     */
    public function getFormattedPublishedDateAttribute()
    {
        if (! $this->published_at) {
            return null;
        }

        return $this->published_at->locale('id')->isoFormat('D MMMM YYYY');
    }

    /**
     * Get the human-readable published date.
     */
    public function getPublishedAtHumanAttribute()
    {
        if (! $this->published_at) {
            return null;
        }

        return $this->published_at->locale('id')->diffForHumans();
    }
}
