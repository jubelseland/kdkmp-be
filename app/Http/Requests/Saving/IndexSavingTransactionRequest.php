<?php

declare(strict_types=1);

namespace App\Http\Requests\Saving;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexSavingTransactionRequest extends FormRequest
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
            'saving_account_id' => ['sometimes', 'integer', 'min:1'],
            'transaction_type' => ['sometimes', 'string', 'max:50'],
            'flow' => ['sometimes', 'string', Rule::in(['deposit', 'withdrawal'])],
            'confirmation_status' => ['sometimes', 'string', Rule::in(['pending', 'confirmed', 'rejected', 'cancelled'])],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'search' => ['sometimes', 'string', 'max:255'],
        ];
    }

    /**
     * @return array{
     *     saving_account_id: int|null,
     *     transaction_type: string|null,
     *     flow: string|null,
     *     confirmation_status: string|null,
     *     date_from: string|null,
     *     date_to: string|null,
     *     search: string|null,
     *     per_page: int
     * }
     */
    public function filters(): array
    {
        return [
            'saving_account_id' => $this->validated('saving_account_id'),
            'transaction_type' => $this->validated('transaction_type'),
            'flow' => $this->validated('flow'),
            'confirmation_status' => $this->validated('confirmation_status'),
            'date_from' => $this->validated('date_from'),
            'date_to' => $this->validated('date_to'),
            'search' => $this->validated('search'),
            'per_page' => (int) ($this->validated('per_page') ?? 15),
        ];
    }
}
