<?php

declare(strict_types=1);

namespace App\Enums;

/** Status kepegawaian anggota koperasi pegawai; menentukan plafon pinjaman dan isian yang wajib. */
enum EmploymentStatus: string
{
    case Asn = 'asn';

    case Pppk = 'pppk';

    case NonAsn = 'non_asn';

    /** Panjang NIP PNS dan nomor induk PPPK. */
    public const NIP_LENGTH = 18;

    public function label(): string
    {
        return match ($this) {
            self::Asn => 'ASN (PNS)',
            self::Pppk => 'PPPK',
            self::NonAsn => 'Non-ASN',
        };
    }

    public function requiresNip(): bool
    {
        return $this !== self::NonAsn;
    }

    /**
     * Golongan yang berlaku untuk status ini; non-ASN tidak punya golongan.
     *
     * @return list<string>
     */
    public function grades(): array
    {
        return match ($this) {
            self::Asn => [
                'I/a', 'I/b', 'I/c', 'I/d',
                'II/a', 'II/b', 'II/c', 'II/d',
                'III/a', 'III/b', 'III/c', 'III/d',
                'IV/a', 'IV/b', 'IV/c', 'IV/d', 'IV/e',
            ],
            self::Pppk => [
                'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX',
                'X', 'XI', 'XII', 'XIII', 'XIV', 'XV', 'XVI', 'XVII',
            ],
            self::NonAsn => [],
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
