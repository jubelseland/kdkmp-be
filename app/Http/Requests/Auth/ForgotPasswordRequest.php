<?php

namespace App\Http\Requests\Auth;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $identifier = $this->input('login') ?? $this->input('email');

        if (is_string($identifier)) {
            $this->merge(['login' => PhoneNumber::normalize($identifier) ?? trim($identifier)]);
        }
    }

    /**
     * "login" berisi email atau nomor HP; "email" lama tetap diterima. Keberadaan akun tidak diungkap.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'login.required' => 'Email atau nomor HP wajib diisi',
        ];
    }
}
