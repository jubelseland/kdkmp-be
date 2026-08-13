<?php

declare(strict_types=1);

namespace App\Http\Requests\Saving;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexSavingWithdrawalRequest extends FormRequest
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
                'requested',
                'approved',
                'rejected',
                'disbursed',
                'cancelled',
            ])],
        ];
    }

    /**
     * @return array{status: string|null, per_page: int}
     */
    public function filters(): array
    {
        return [
            'status' => $this->validated('status'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
