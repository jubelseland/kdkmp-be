<?php

declare(strict_types=1);

namespace App\Http\Requests\ProgramTabungan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexProgramObligationRequest extends FormRequest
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
            'status' => ['sometimes', 'string', Rule::in(['pending', 'paid', 'overdue'])],
            'period_year' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
            'period_month' => ['sometimes', 'integer', 'min:1', 'max:12'],
        ];
    }

    /**
     * @return array{
     *     status: string|null,
     *     period_year: int|null,
     *     period_month: int|null,
     *     per_page: int
     * }
     */
    public function filters(): array
    {
        return [
            'status' => $this->validated('status'),
            'period_year' => $this->validated('period_year'),
            'period_month' => $this->validated('period_month'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
