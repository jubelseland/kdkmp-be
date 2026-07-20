<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexProductRequest extends FormRequest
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
            'store_id' => ['sometimes', 'integer', 'min:1'],
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'type' => ['sometimes', 'array'],
            'type.*' => ['string', Rule::in(['grocery', 'pharmacy', 'general'])],
            'is_featured' => ['sometimes', 'boolean'],
            'in_stock' => ['sometimes', 'boolean'],
            'search' => ['sometimes', 'string', 'max:255'],
            'sort_by' => ['sometimes', 'string', Rule::in(['name', 'price_asc', 'price_desc', 'newest'])],
            'min_price' => ['sometimes', 'numeric', 'min:0'],
            'max_price' => ['sometimes', 'numeric', 'min:0', 'gte:min_price'],
        ];
    }

    /**
     * @return array{
     *     store_id: int|null,
     *     category_id: int|null,
     *     type: list<string>|null,
     *     is_featured: bool|null,
     *     in_stock: bool,
     *     search: string|null,
     *     sort_by: string,
     *     min_price: float|null,
     *     max_price: float|null,
     *     per_page: int
     * }
     */
    public function filters(): array
    {
        return [
            'store_id' => $this->validated('store_id'),
            'category_id' => $this->validated('category_id'),
            'type' => $this->validated('type'),
            'is_featured' => $this->has('is_featured') ? $this->boolean('is_featured') : null,
            'in_stock' => $this->has('in_stock') ? $this->boolean('in_stock') : true,
            'search' => $this->validated('search'),
            'sort_by' => $this->validated('sort_by') ?? 'name',
            'min_price' => isset($this->validated()['min_price']) ? (float) $this->validated('min_price') : null,
            'max_price' => isset($this->validated()['max_price']) ? (float) $this->validated('max_price') : null,
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
