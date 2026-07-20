<?php

declare(strict_types=1);

namespace App\Http\Requests\ProgramTabungan;

use Illuminate\Foundation\Http\FormRequest;

class IndexProgramPackageRequest extends FormRequest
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
            'program_type_id' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'string', 'max:255'],
        ];
    }

    /**
     * @return array{program_type_id: int|null, search: string|null, per_page: int}
     */
    public function filters(): array
    {
        return [
            'program_type_id' => $this->validated('program_type_id'),
            'search' => $this->validated('search'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
