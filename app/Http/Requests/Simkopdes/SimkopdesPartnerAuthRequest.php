<?php

namespace App\Http\Requests\Simkopdes;

use Illuminate\Foundation\Http\FormRequest;

class SimkopdesPartnerAuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'source_identification_number' => ['required', 'string', 'max:255'],
        ];
    }
}
