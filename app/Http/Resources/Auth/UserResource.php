<?php

namespace App\Http\Resources\Auth;

use App\Http\Resources\ApiJsonResource;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @mixin User
 */
class UserResource extends ApiJsonResource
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
            'phone' => $this->phone,
            'phone_verified' => $this->phone_verified_at !== null,
            'email_verified_at' => $this->email_verified_at?->toISOString(),
            'cooperative' => $this->cooperative ? [
                'id' => $this->cooperative->id,
                'name' => $this->cooperative->name,
                'code' => $this->cooperative->code,
            ] : null,
            'roles' => $this->roles->map(fn ($role) => [
                'id' => $role->id,
                'name' => $role->name,
            ]),
            'is_courier' => $this->courier()->exists(),
            'member' => new MemberResource($this->whenLoaded('member')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
