<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CooperativeGalleryPhoto extends Model
{
    protected $fillable = ['cooperative_id', 'title', 'caption', 'image_path', 'taken_on', 'sort_order'];

    protected $casts = ['taken_on' => 'date'];

    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /** Foto contoh berada di public/assets; unggahan koperasi lewat proxy media. */
    public function getUrlAttribute(): string
    {
        return Str::startsWith($this->image_path, 'assets/')
            ? asset($this->image_path)
            : (\App\Support\MediaUrl::fromKey($this->image_path) ?? asset('assets/images/og-hub.jpg'));
    }
}
