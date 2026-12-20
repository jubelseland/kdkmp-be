<?php

declare(strict_types=1);

namespace App\Http\Requests\Member;

use Illuminate\Foundation\Http\FormRequest;

class ResetPaymentPinRequest extends FormRequest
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
            'code' => ['required', 'string', 'digits:6'],
            'pin' => ['required', 'string', 'digits:6', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.digits' => 'Kode WhatsApp harus terdiri dari 6 angka.',
            'pin.digits' => 'PIN baru harus terdiri dari 6 angka.',
            'pin.confirmed' => 'Konfirmasi PIN baru tidak sama.',
        ];
    }
}
