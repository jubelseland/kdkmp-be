<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexProductCategoryRequest extends FormRequest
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

        if ($this->has('include_children')) {
            $this->merge([
                'include_children' => filter_var(
                    $this->input('include_children'),
                    FILTER_VALIDATE_BOOLEAN,
                    FILTER_NULL_ON_FAILURE
                ),
            ]);
        }

        if ($this->exists('parent_id') && $this->input('parent_id') === '') {
            $this->merge(['parent_id' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'array'],
            'type.*' => ['string', Rule::in(['grocery', 'pharmacy', 'general'])],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'include_children' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     type: list<string>|null,
     *     parent_mode: 'root'|'all'|'specific',
     *     parent_id: int|null,
     *     include_children: bool
     * }
     */
    public function filters(): array
    {
        $parentMode = 'root';
        $parentId = null;

        if ($this->exists('parent_id')) {
            $rawParentId = $this->input('parent_id');

            if ($rawParentId === null || $rawParentId === '') {
                $parentMode = 'all';
            } else {
                $parentMode = 'specific';
                $parentId = (int) $rawParentId;
            }
        }

        return [
            'type' => $this->validated('type'),
            'parent_mode' => $parentMode,
            'parent_id' => $parentId,
            'include_children' => $this->has('include_children') ? $this->boolean('include_children') : false,
        ];
    }
}
