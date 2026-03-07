<?php

namespace App\Http\Resources\Courier;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourierEducationContentResource extends JsonResource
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
      'title' => $this->title,
      'description' => $this->description,
      'content' => $this->content,
      'slug' => $this->slug,
      'status' => $this->status,
      'published_at' => $this->published_at ? $this->published_at->format('Y-m-d H:i:s') : null,
      'author' => $this->when($this->relationLoaded('author'), function () {
        return [
          'id' => $this->author->id,
          'name' => $this->author->name,
        ];
      }),
      'created_at' => $this->created_at->format('Y-m-d H:i:s'),
      'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
    ];
  }
}
