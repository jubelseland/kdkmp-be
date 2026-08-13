<?php

declare(strict_types=1);

namespace App\Http\Requests\ProgramTabungan;

use Illuminate\Foundation\Http\FormRequest;

class IndexProgramTypeRequest extends FormRequest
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
        ];
    }

    /**
     * @return array{per_page: int}
     */
    public function filters(): array
    {
        return [
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
