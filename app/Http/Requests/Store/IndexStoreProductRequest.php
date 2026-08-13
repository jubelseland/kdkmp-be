<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use Illuminate\Foundation\Http\FormRequest;

class IndexStoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['is_featured', 'in_stock'] as $field) {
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
            'is_featured' => ['sometimes', 'boolean'],
            'in_stock' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{is_featured: bool|null, in_stock: bool, per_page: int}
     */
    public function filters(): array
    {
        return [
            'is_featured' => $this->has('is_featured') ? $this->boolean('is_featured') : null,
            'in_stock' => $this->has('in_stock') ? $this->boolean('in_stock') : true,
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
