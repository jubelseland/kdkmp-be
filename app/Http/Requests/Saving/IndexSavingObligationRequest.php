<?php

declare(strict_types=1);

namespace App\Http\Requests\Saving;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexSavingObligationRequest extends FormRequest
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
            'saving_type_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array{
     *     status: string|null,
     *     period_year: int|null,
     *     period_month: int|null,
     *     saving_type_id: int|null,
     *     per_page: int
     * }
     */
    public function filters(): array
    {
        return [
            'status' => $this->validated('status'),
            'period_year' => $this->validated('period_year'),
            'period_month' => $this->validated('period_month'),
            'saving_type_id' => $this->validated('saving_type_id'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
