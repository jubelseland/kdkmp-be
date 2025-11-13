<?php

namespace App\Http\Resources\Saving;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SavingAccountResource extends JsonResource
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
      'account_number' => $this->account_number,
      'balance' => (float) $this->balance,
      'total_deposits' => (float) $this->total_deposits,
      'total_withdrawals' => (float) $this->total_withdrawals,
      'saving_type' => $this->when($this->relationLoaded('savingType'), [
        'id' => $this->savingType->id,
        'name' => $this->savingType->name,
        'code' => $this->savingType->code,
        'description' => $this->savingType->description,
      ]),
      'member' => $this->when($this->relationLoaded('member'), [
        'id' => $this->member->id,
        'member_number' => $this->member->member_number,
        'full_name' => $this->member->full_name,
      ]),
      'cooperative' => $this->when($this->relationLoaded('cooperative'), [
        'id' => $this->cooperative->id,
        'name' => $this->cooperative->name,
        'code' => $this->cooperative->code,
      ]),
      'created_at' => $this->created_at->format('Y-m-d H:i:s'),
      'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
    ];
  }
}

