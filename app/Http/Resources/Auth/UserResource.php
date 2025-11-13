<?php

namespace App\Http\Resources\Auth;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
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
      'email' => $this->email,
      'email_verified_at' => $this->email_verified_at?->format('Y-m-d H:i:s'),
      'cooperative' => $this->cooperative ? [
        'id' => $this->cooperative->id,
        'name' => $this->cooperative->name,
        'code' => $this->cooperative->code,
      ] : null,
      'roles' => $this->roles->map(fn($role) => [
        'id' => $role->id,
        'name' => $role->name,
      ]),
      'member' => new MemberResource($this->whenLoaded('member')),
      'created_at' => $this->created_at->format('Y-m-d H:i:s'),
      'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
    ];
  }
}

