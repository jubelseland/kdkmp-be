<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

class CalculateShippingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'delivery_address_id' => ['required_without_all:destination_latitude,destination_longitude', 'integer', 'exists:member_addresses,id'],
            'destination_latitude' => ['required_without:delivery_address_id', 'numeric', 'between:-90,90'],
            'destination_longitude' => ['required_without:delivery_address_id', 'numeric', 'between:-180,180'],
            'total_weight' => ['nullable', 'numeric', 'min:0'],
            'cart_item_ids' => ['nullable', 'array'],
            'cart_item_ids.*' => ['integer', 'exists:carts,id'],
        ];
    }
}
