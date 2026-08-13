<?php

declare(strict_types=1);

namespace App\Http\Requests\Saving;

use Illuminate\Foundation\Http\FormRequest;

class IndexSavingTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['is_mandatory', 'is_withdrawable'] as $field) {
            if ($this->has($field)) {
                $this->merge([
                    $field => filter_var($this->input($field), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
                ]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'is_mandatory' => ['sometimes', 'boolean'],
            'is_withdrawable' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{is_mandatory: bool|null, is_withdrawable: bool|null, per_page: int}
     */
    public function filters(): array
    {
        return [
            'is_mandatory' => $this->has('is_mandatory') ? $this->boolean('is_mandatory') : null,
            'is_withdrawable' => $this->has('is_withdrawable') ? $this->boolean('is_withdrawable') : null,
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
