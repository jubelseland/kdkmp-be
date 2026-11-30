<?php

namespace App\Http\Resources\ProgramTabungan;

use App\Http\Resources\ApiJsonResource;
use App\Models\ProgramPackage;
use App\Support\MediaUrl;
use Illuminate\Http\Request;

/**
 * @mixin ProgramPackage
 */
class ProgramPackageResource extends ApiJsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => (float) $this->price,
            'images' => $this->images ? array_map(fn ($image) => MediaUrl::fromKey($image), $this->images) : [],
            'is_active' => $this->is_active,
            'program_type' => $this->when(
                $this->relationLoaded('programType') && $this->programType,
                function () {
                    return [
                        'id' => $this->programType->id,
                        'code' => $this->programType->code,
                        'name' => $this->programType->name,
                        'icon' => MediaUrl::fromKey($this->programType->icon),
                    ];
                }
            ),
            'partner' => $this->when(
                $this->relationLoaded('partner') && $this->partner,
                function () {
                    return [
                        'id' => $this->partner->id,
                        'name' => $this->partner->name,
                        'phone' => $this->partner->phone,
                        'email' => $this->partner->email,
                    ];
                }
            ),
            'variants' => $this->whenLoaded('variants', function () {
                return ProgramPackageVariantResource::collection($this->variants);
            }),
            'variants_count' => $this->whenLoaded('variants', fn () => $this->variants->count()),
            'has_variants' => $this->whenLoaded('variants', fn () => $this->variants->count() > 0),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
