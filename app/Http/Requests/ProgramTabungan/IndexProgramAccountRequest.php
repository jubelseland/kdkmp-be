<?php

declare(strict_types=1);

namespace App\Http\Requests\ProgramTabungan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexProgramAccountRequest extends FormRequest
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
            'status' => ['sometimes', 'string', Rule::in([
                'saving',
                'target_reached',
                'booking_requested',
                'booking_processed',
                'booking_completed',
                'cancelled',
            ])],
            'program_package_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array{status: string|null, program_package_id: int|null, per_page: int}
     */
    public function filters(): array
    {
        return [
            'status' => $this->validated('status'),
            'program_package_id' => $this->validated('program_package_id'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
