<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('type') && ! is_array($this->input('type'))) {
            $this->merge(['type' => [$this->input('type')]]);
        }

        if ($this->has('is_active')) {
            $this->merge([
                'is_active' => filter_var($this->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'type' => ['sometimes', 'array'],
            'type.*' => ['string', Rule::in(['grocery', 'pharmacy', 'general'])],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{type: list<string>|null, is_active: bool, per_page: int}
     */
    public function filters(): array
    {
        return [
            'type' => $this->validated('type'),
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : true,
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
