<?php

declare(strict_types=1);

namespace App\Http\Requests\Member;

use Illuminate\Foundation\Http\FormRequest;

class StoreMemberResignationRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan pengunduran diri wajib diisi',
            'reason.string' => 'Alasan pengunduran diri harus berupa teks',
            'reason.min' => 'Alasan pengunduran diri minimal 10 karakter',
            'reason.max' => 'Alasan pengunduran diri maksimal 1000 karakter',
        ];
    }
}
