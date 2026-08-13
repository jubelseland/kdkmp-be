<?php

declare(strict_types=1);

namespace App\Http\Requests\Member;

use Illuminate\Foundation\Http\FormRequest;

class IndexNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('unread_only')) {
            $this->merge([
                'unread_only' => filter_var($this->input('unread_only'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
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
            'unread_only' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{unread_only: bool, per_page: int}
     */
    public function filters(): array
    {
        return [
            'unread_only' => (bool) ($this->validated('unread_only') ?? false),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
