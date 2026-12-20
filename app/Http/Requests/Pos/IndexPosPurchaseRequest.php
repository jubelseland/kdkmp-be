<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPosPurchaseRequest extends FormRequest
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
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'string', Rule::in(['completed', 'refunded'])],
            'start_date' => ['sometimes', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    /**
     * @return array{status: string|null, start_date: string|null, end_date: string|null, per_page: int}
     */
    public function filters(): array
    {
        return [
            'status' => $this->validated('status'),
            'start_date' => $this->validated('start_date'),
            'end_date' => $this->validated('end_date'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
