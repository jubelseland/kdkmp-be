<?php

declare(strict_types=1);

namespace App\Http\Requests\Courier;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexCourierWalletTransactionRequest extends FormRequest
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
            'type' => ['sometimes', 'string', Rule::in(['credit', 'debit'])],
            'reference_type' => ['sometimes', 'string', 'max:50'],
            'start_date' => ['sometimes', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    /**
     * @return array{type: string|null, reference_type: string|null, start_date: string|null, end_date: string|null, per_page: int}
     */
    public function filters(): array
    {
        return [
            'type' => $this->validated('type'),
            'reference_type' => $this->validated('reference_type'),
            'start_date' => $this->validated('start_date'),
            'end_date' => $this->validated('end_date'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
