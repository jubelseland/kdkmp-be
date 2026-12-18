<?php

namespace App\Enums\Concerns;

use Illuminate\Support\Str;

/**
 * Pilihan data anggota: nilai case adalah kode yang disimpan di database, label() untuk ditampilkan.
 */
trait HasMemberOptions
{
    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * Mengenali kode maupun label tanpa memedulikan huruf besar, spasi, dan tanda baca.
     */
    public static function fromInput(?string $input): ?self
    {
        $needle = Str::slug((string) $input, '_');

        if ($needle === '') {
            return null;
        }

        foreach (self::cases() as $case) {
            if ($needle === $case->value || $needle === Str::slug($case->label(), '_')) {
                return $case;
            }
        }

        return null;
    }

    /**
     * Label untuk nilai tersimpan; nilai lama yang tidak dikenal ditampilkan apa adanya.
     */
    public static function labelFor(?string $value): ?string
    {
        return self::fromInput($value)?->label() ?? $value;
    }
}
