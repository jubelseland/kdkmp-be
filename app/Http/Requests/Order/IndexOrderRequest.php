<?php

declare(strict_types=1);

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexOrderRequest extends FormRequest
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
            'status' => ['sometimes', 'string', Rule::in([
                'pending',
                'confirmed',
                'processed',
                'on_delivery',
                'delivered',
                'completed',
                'cancelled',
            ])],
            'delivery_type' => ['sometimes', 'string', Rule::in(['pickup', 'delivery'])],
            'start_date' => ['sometimes', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'type' => ['sometimes', 'string', Rule::in(['grocery', 'pharmacy', 'general'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array{
     *     status: string|null,
     *     delivery_type: string|null,
     *     from_date: string|null,
     *     to_date: string|null,
     *     product_type: string|null,
     *     search: string|null,
     *     per_page: int
     * }
     */
    public function filters(): array
    {
        return [
            'status' => $this->validated('status'),
            'delivery_type' => $this->validated('delivery_type'),
            'from_date' => $this->validated('start_date'),
            'to_date' => $this->validated('end_date'),
            'product_type' => $this->validated('type'),
            'search' => filled($this->validated('search')) ? trim((string) $this->validated('search')) : null,
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
