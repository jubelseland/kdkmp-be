<?php

namespace App\Services;

use App\Data\StoreStoreResult;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreService
{
    /**
     * Buat toko baru, atau pulihkan dari arsip jika slug yang sama pernah dipakai.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrRestore(array $data, int $cooperativeId): StoreStoreResult
    {
        $data['cooperative_id'] = $cooperativeId;
        $baseSlug = Str::slug((string) ($data['name'] ?? '')) ?: 'toko';

        return DB::transaction(function () use ($data, $cooperativeId, $baseSlug): StoreStoreResult {
            $active = Store::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('slug', $baseSlug)
                ->first();

            if ($active) {
                throw ValidationException::withMessages([
                    'name' => "Toko \"{$active->name}\" dengan slug \"{$baseSlug}\" sudah ada.",
                ]);
            }

            $trashed = Store::onlyTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('slug', $baseSlug)
                ->first();

            if ($trashed) {
                $trashed->restore();
                $trashed->fill($data);
                $trashed->cooperative_id = $cooperativeId;
                $trashed->slug = $baseSlug;
                $trashed->save();

                return new StoreStoreResult($trashed->fresh(), true);
            }

            $store = new Store;
            $store->fill($data);
            $store->cooperative_id = $cooperativeId;
            $store->slug = $store->generateUniqueSlug((string) $data['name']);
            $store->save();

            return new StoreStoreResult($store->fresh(), false);
        });
    }
}
