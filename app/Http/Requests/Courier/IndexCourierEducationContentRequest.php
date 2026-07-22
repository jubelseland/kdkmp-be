<?php

declare(strict_types=1);

namespace App\Http\Requests\Courier;

use Illuminate\Foundation\Http\FormRequest;

class IndexCourierEducationContentRequest extends FormRequest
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
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array{search: string|null, per_page: int}
     */
    public function filters(): array
    {
        return [
            'search' => $this->validated('search'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
