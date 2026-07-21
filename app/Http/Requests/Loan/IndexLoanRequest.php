<?php

declare(strict_types=1);

namespace App\Http\Requests\Loan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexLoanRequest extends FormRequest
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
                'approved',
                'rejected',
                'active',
                'completed',
                'defaulted',
                'cancelled',
            ])],
            'loan_type_id' => ['sometimes', 'integer', 'min:1'],
            'from_date' => ['sometimes', 'date_format:Y-m-d'],
            'to_date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from_date'],
        ];
    }

    /**
     * @return array{
     *     status: string|null,
     *     loan_type_id: int|null,
     *     from_date: string|null,
     *     to_date: string|null,
     *     per_page: int
     * }
     */
    public function filters(): array
    {
        return [
            'status' => $this->validated('status'),
            'loan_type_id' => $this->validated('loan_type_id'),
            'from_date' => $this->validated('from_date'),
            'to_date' => $this->validated('to_date'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
