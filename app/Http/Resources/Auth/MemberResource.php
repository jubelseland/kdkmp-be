<?php

namespace App\Http\Resources\Auth;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class MemberResource extends ApiJsonResource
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
            'member_number' => $this->member_number,
            'nik' => $this->nik,
            'full_name' => $this->full_name,
            'birth_place' => $this->birth_place,
            'birth_date' => $this->birth_date?->format('Y-m-d'),
            'gender' => $this->gender,
            'address' => $this->address,
            'phone' => $this->phone,
            'occupation' => $this->occupation,
            'education' => $this->education,
            'monthly_income' => $this->monthly_income ? (float) $this->monthly_income : null,
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_phone' => $this->emergency_contact_phone,
            'membership_status' => $this->membership_status,
            'join_date' => $this->join_date?->format('Y-m-d'),
            'resign_date' => $this->resign_date?->format('Y-m-d'),
            'profile_photo' => $this->profile_photo,
            'cooperative' => $this->when($this->relationLoaded('cooperative'), [
                'id' => $this->cooperative->id,
                'name' => $this->cooperative->name,
                'code' => $this->cooperative->code,
            ]),
            'user' => $this->when($this->relationLoaded('user'), [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
