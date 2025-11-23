<?php

namespace App\Http\Requests\Courier;

use Illuminate\Foundation\Http\FormRequest;

class AddBankAccountRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:100'],
            'account_number' => ['required', 'string', 'max:50'],
            'account_holder_name' => ['required', 'string', 'max:255'],
            'is_primary' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'bank_name.required' => 'Nama bank wajib diisi',
            'bank_name.max' => 'Nama bank maksimal 100 karakter',
            'account_number.required' => 'Nomor rekening wajib diisi',
            'account_number.max' => 'Nomor rekening maksimal 50 karakter',
            'account_holder_name.required' => 'Nama pemilik rekening wajib diisi',
            'account_holder_name.max' => 'Nama pemilik rekening maksimal 255 karakter',
            'is_primary.boolean' => 'Status primary harus berupa boolean',
        ];
    }
}
