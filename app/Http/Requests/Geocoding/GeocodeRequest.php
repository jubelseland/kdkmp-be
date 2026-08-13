<?php

declare(strict_types=1);

namespace App\Http\Requests\Geocoding;

use Illuminate\Foundation\Http\FormRequest;

class GeocodeRequest extends FormRequest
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
            'address' => ['required', 'string', 'min:5', 'max:500'],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2'],
        ];
    }
}
