<?php

namespace App\Http\Resources\Store;

use App\Support\MediaUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StoreResource extends JsonResource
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
      'slug' => $this->slug,
      'store_type' => $this->store_type,
      'description' => $this->description,
      'logo' => MediaUrl::fromKey($this->logo),
      'address' => $this->address,
      'phone' => $this->phone,
      'operating_hours' => $this->operating_hours,
      'is_active' => $this->is_active,
      'display_order' => $this->display_order,
      'created_at' => $this->created_at->format('Y-m-d H:i:s'),
      'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
    ];
  }
}

