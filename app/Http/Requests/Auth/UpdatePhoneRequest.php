<?php

namespace App\Http\Requests\Auth;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($phone = PhoneNumber::normalize($this->string('phone')->value())) {
            $this->merge(['phone' => $phone]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'phone' => ['required', 'string', 'regex:/^628\d{7,12}$/', Rule::unique('users', 'phone')->ignore($this->user()->id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => 'Nomor HP wajib diisi',
            'phone.regex' => 'Format nomor HP tidak valid',
            'phone.unique' => 'Nomor HP sudah terdaftar',
            'current_password.required' => 'Password saat ini wajib diisi',
        ];
    }
}
