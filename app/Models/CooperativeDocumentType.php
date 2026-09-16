<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master jenis dokumen wajib KDKMP (item 2.2 rencana kerja portal pimpinan).
 * Daftar dikelola dinas lewat panel, bukan hardcode — daftar resminya masih
 * keputusan terbuka (lihat docs/product/portal-pimpinan.md poin 5).
 */
class CooperativeDocumentType extends Model
{
    protected $fillable = [
        'code',
        'name',
        'is_required',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CooperativeDocument::class);
    }
}
