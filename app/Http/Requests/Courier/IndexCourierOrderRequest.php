<?php

declare(strict_types=1);

namespace App\Http\Requests\Courier;

use Illuminate\Foundation\Http\FormRequest;

class IndexCourierOrderRequest extends FormRequest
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
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'string', 'max:50'],
            'payment_method_type' => ['sometimes', 'string', 'max:50'],
            'from_date' => ['sometimes', 'date_format:Y-m-d'],
            'to_date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from_date'],
        ];
    }

    /**
     * @return array{status: string|null, payment_method_type: string|null, from_date: string|null, to_date: string|null, per_page: int}
     */
    public function filters(): array
    {
        return [
            'status' => $this->validated('status'),
            'payment_method_type' => $this->validated('payment_method_type'),
            'from_date' => $this->validated('from_date'),
            'to_date' => $this->validated('to_date'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
