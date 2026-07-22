<?php

declare(strict_types=1);

namespace App\Http\Requests\Geocoding;

use Illuminate\Foundation\Http\FormRequest;

class ValidateCoordinatesRequest extends FormRequest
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
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
        ];
    }
}
