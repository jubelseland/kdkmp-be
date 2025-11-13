<?php

namespace App\Http\Resources\Member;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
  /**
   * Transform the resource into an array.
   *
   * @return array<string, mixed>
   */
  public function toArray(Request $request): array
  {
    $data = $this->data;

    return [
      'id' => $this->id,
      'type' => $data['type'] ?? 'unknown',
      'title' => $data['title'] ?? 'Notifikasi',
      'message' => $data['message'] ?? '',
      'is_read' => $this->read_at !== null,
      'read_at' => $this->read_at,
      'created_at' => $this->created_at,
      'data' => $data,
    ];
  }
}

