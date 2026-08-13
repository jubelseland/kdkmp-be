<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexCooperativeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Kompatibilitas flow lama: tanpa type dianggap kdkmp (wajib village_id).
        if (blank($this->input('type'))) {
            $this->merge(['type' => 'kdkmp']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::in(['kdkmp', 'umum'])],
            'village_id' => ['required_if:type,kdkmp', 'integer', 'exists:villages,id'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'village_id.required_if' => 'village_id wajib diisi untuk tipe kdkmp.',
        ];
    }

    /**
     * @return array{type: string, village_id: int|null, search: string|null, per_page: int}
     */
    public function filters(): array
    {
        return [
            'type' => (string) $this->validated('type'),
            'village_id' => $this->validated('village_id') !== null ? (int) $this->validated('village_id') : null,
            'search' => $this->validated('search'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
