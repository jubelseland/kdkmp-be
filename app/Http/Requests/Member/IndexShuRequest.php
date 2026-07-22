<?php

declare(strict_types=1);

namespace App\Http\Requests\Member;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexShuRequest extends FormRequest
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
            'status' => ['sometimes', 'string', Rule::in(['pending', 'approved', 'paid', 'cancelled'])],
            'year' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
        ];
    }

    /**
     * @return array{status: string|null, year: int|null, per_page: int}
     */
    public function filters(): array
    {
        return [
            'status' => $this->validated('status'),
            'year' => $this->validated('year') !== null ? (int) $this->validated('year') : null,
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
