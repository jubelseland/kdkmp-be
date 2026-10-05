<?php

declare(strict_types=1);

namespace App\Http\Requests\ProgramTabungan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexProgramTransactionRequest extends FormRequest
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
            'transaction_type' => ['sometimes', 'string', Rule::in(['deposit', 'withdrawal', 'booking', 'refund'])],
            'confirmation_status' => ['sometimes', 'string', Rule::in(['pending', 'confirmed', 'rejected', 'cancelled'])],
            'start_date' => ['sometimes', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'search' => ['sometimes', 'string', 'max:255'],
        ];
    }

    /**
     * @return array{
     *     transaction_type: string|null,
     *     confirmation_status: string|null,
     *     start_date: string|null,
     *     end_date: string|null,
     *     search: string|null,
     *     per_page: int
     * }
     */
    public function filters(): array
    {
        return [
            'transaction_type' => $this->validated('transaction_type'),
            'confirmation_status' => $this->validated('confirmation_status'),
            'start_date' => $this->validated('start_date'),
            'end_date' => $this->validated('end_date'),
            'search' => $this->validated('search'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
