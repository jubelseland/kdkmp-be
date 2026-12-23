<?php

declare(strict_types=1);

namespace App\Http\Requests\Report;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexReportTransactionRequest extends FormRequest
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
            'type' => ['sometimes', 'string', Rule::in(['savings', 'loans', 'orders', 'withdrawals', 'programs', 'shu'])],
            'status' => ['sometimes', 'string', 'max:50'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    /**
     * @return array{
     *     type: string|null,
     *     status: string|null,
     *     date_from: string|null,
     *     date_to: string|null,
     *     per_page: int
     * }
     */
    public function filters(): array
    {
        return [
            'type' => $this->validated('type'),
            'status' => $this->validated('status'),
            'date_from' => $this->validated('date_from'),
            'date_to' => $this->validated('date_to'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
