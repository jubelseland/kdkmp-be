<?php

namespace App\Http\Requests\Auth\Concerns;

use App\Enums\Education;
use App\Enums\Occupation;

/**
 * Pekerjaan dan pendidikan boleh dikirim sebagai kode atau label; yang disimpan selalu kodenya.
 * Nilai yang tidak dikenal dibiarkan agar ditolak oleh aturan validasi.
 */
trait NormalizesMemberOptions
{
    protected function normalizeMemberOptions(): void
    {
        foreach (['occupation' => Occupation::class, 'education' => Education::class] as $field => $options) {
            $value = $this->input($field);
            $option = is_string($value) ? $options::fromInput($value) : null;

            if ($option) {
                $this->merge([$field => $option->value]);
            }
        }
    }
}
