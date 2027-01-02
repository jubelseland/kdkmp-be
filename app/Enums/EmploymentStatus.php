<?php

declare(strict_types=1);

namespace App\Enums;

/** Status kepegawaian anggota koperasi pegawai; menentukan plafon pinjaman dan isian yang wajib. */
enum EmploymentStatus: string
{
    /** Termasuk CPNS. */
    case Pns = 'pns';

    /** Penuh waktu maupun paruh waktu; plafonnya sama. */
    case Pppk = 'pppk';

    case NonAsn = 'non_asn';

    case Retired = 'retired';

    /** Panjang NIP PNS dan nomor induk PPPK. */
    public const NIP_LENGTH = 18;

    public function label(): string
    {
        return match ($this) {
            self::Pns => 'PNS',
            self::Pppk => 'PPPK',
            self::NonAsn => 'Non-ASN',
            self::Retired => 'Pensiunan',
        };
    }

    public function requiresNip(): bool
    {
        return in_array($this, [self::Pns, self::Pppk], true);
    }

    /** Nomor pegawai non-ASN tidak punya format baku; selain itu NIP harus 18 angka. */
    public function acceptsNip(string $nip): bool
    {
        return $this === self::NonAsn || preg_match('/^\d{'.self::NIP_LENGTH.'}$/', $nip) === 1;
    }

    /** Pensiunan boleh tanpa OPD; bila diisi, itu OPD terakhirnya. */
    public function requiresAgency(): bool
    {
        return $this !== self::Retired;
    }

    public function serviceEndDateLabel(): string
    {
        return match ($this) {
            self::Pns, self::Retired => 'Tanggal Pensiun',
            self::Pppk, self::NonAsn => 'Akhir Kontrak',
        };
    }

    /**
     * Golongan yang berlaku untuk status ini; non-ASN dan pensiunan tidak memakai golongan.
     *
     * @return list<string>
     */
    public function grades(): array
    {
        return match ($this) {
            self::Pns => [
                'I/a', 'I/b', 'I/c', 'I/d',
                'II/a', 'II/b', 'II/c', 'II/d',
                'III/a', 'III/b', 'III/c', 'III/d',
                'IV/a', 'IV/b', 'IV/c', 'IV/d', 'IV/e',
            ],
            self::Pppk => [
                'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX',
                'X', 'XI', 'XII', 'XIII', 'XIV', 'XV', 'XVI', 'XVII',
            ],
            self::NonAsn, self::Retired => [],
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
