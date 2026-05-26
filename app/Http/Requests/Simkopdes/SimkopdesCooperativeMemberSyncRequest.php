<?php

namespace App\Http\Requests\Simkopdes;

use Illuminate\Foundation\Http\FormRequest;

class SimkopdesCooperativeMemberSyncRequest extends FormRequest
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
            'data' => ['required', 'string'],
        ];
    }
}
