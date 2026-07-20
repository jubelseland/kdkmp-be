<?php

declare(strict_types=1);

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexCartRequest extends FormRequest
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
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'array'],
            'type.*' => ['string', Rule::in(['grocery', 'pharmacy', 'general'])],
        ];
    }

    /**
     * @return array{type: list<string>|null}
     */
    public function filters(): array
    {
        return [
            'type' => $this->validated('type'),
        ];
    }
}
