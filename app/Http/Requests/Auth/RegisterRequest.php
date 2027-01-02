<?php

namespace App\Http\Requests\Auth;

use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($phone = PhoneNumber::normalize($this->string('phone')->value())) {
            $this->merge(['phone' => $phone]);
        }

        // Server satu koperasi: pilihan dari aplikasi diabaikan agar tidak bisa mendaftar ke koperasi lain.
        if (filled($cooperativeId = config('auth.registration_cooperative_id'))) {
            $this->merge(['cooperative_id' => $cooperativeId]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'unique:users'],
            'phone' => ['required', 'string', 'regex:/^628\d{7,12}$/', 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'cooperative_id' => ['required', 'integer', 'exists:cooperatives,id'],
            'registration_token' => [config('auth.phone_verification') ? 'required' : 'nullable', 'string', 'max:255'],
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
            'name.required' => 'Nama wajib diisi',
            'name.max' => 'Nama maksimal 255 karakter',
            'phone.required' => 'Nomor HP wajib diisi',
            'phone.regex' => 'Format nomor HP tidak valid',
            'phone.unique' => 'Nomor HP sudah terdaftar',
            'email.email' => 'Format email tidak valid',
            'email.unique' => 'Email sudah terdaftar',
            'password.required' => 'Password wajib diisi',
            'password.confirmed' => 'Konfirmasi password tidak cocok',
            'cooperative_id.required' => 'Koperasi wajib dipilih',
            'cooperative_id.exists' => 'Koperasi tidak ditemukan',
            'registration_token.required' => 'Verifikasi nomor HP Anda lewat WhatsApp terlebih dahulu',
        ];
    }
}
