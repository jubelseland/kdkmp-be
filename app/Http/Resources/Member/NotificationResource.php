<?php

declare(strict_types=1);

namespace App\Http\Resources\Member;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * @mixin DatabaseNotification
 */
class NotificationResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $data */
        $data = is_array($this->data) ? $this->data : [];

        return [
            'id' => $this->id,
            'type' => (string) ($data['type'] ?? 'unknown'),
            'title' => (string) ($data['title'] ?? 'Notifikasi'),
            'message' => (string) ($data['message'] ?? ''),
            'is_read' => $this->read_at !== null,
            'read_at' => $this->read_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'data' => $data,
        ];
    }
}
