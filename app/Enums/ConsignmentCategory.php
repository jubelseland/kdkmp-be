<?php

declare(strict_types=1);

namespace App\Enums;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Jenis barang titipan. Menentukan jadwal hitung sisa, hari peringatan bawaan, tanggal kedaluwarsa wajib atau
 * tidak, dan batas penitip mengambil barangnya.
 */
enum ConsignmentCategory: string
{
    case WetFood = 'wet_food';
    case PackagedFood = 'packaged_food';
    case Farm = 'farm';
    case Craft = 'craft';

    /** Batas ambil barang retur sejak penitip diberi tahu (hari). */
    public const PICKUP_DAYS = 14;

    public function label(): string
    {
        return match ($this) {
            self::WetFood => 'Makanan basah',
            self::PackagedFood => 'Makanan kemasan',
            self::Farm => 'Hasil tani',
            self::Craft => 'Kerajinan dan lainnya',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }

    /** Jadwal hitung sisa barang. */
    public function scheduleLabel(): string
    {
        return match ($this) {
            self::WetFood => 'tiap hari',
            self::PackagedFood, self::Farm => 'tiap minggu',
            self::Craft => 'tiap bulan',
        };
    }

    public function defaultAlertDays(): int
    {
        return $this === self::WetFood ? 0 : 7;
    }

    /** Kerajinan tidak bisa basi, jadi tanggalnya boleh kosong. */
    public function requiresExpiryDate(): bool
    {
        return $this !== self::Craft;
    }

    /** Makanan olahan rumahan; hasil tani segar tidak termasuk. */
    public function isProcessedFood(): bool
    {
        return $this === self::WetFood || $this === self::PackagedFood;
    }

    /** Makanan basah dihitung pada hari titipnya, saat toko tutup; jenis lain di akhir minggu atau akhir bulan. */
    public function isCountedDaily(): bool
    {
        return $this === self::WetFood;
    }

    /** Makanan basah ditunggu hanya sampai toko tutup pada hari yang sama. */
    public function isPickedUpSameDay(): bool
    {
        return $this === self::WetFood;
    }

    /**
     * Akhir periode berikutnya: hari itu juga, akhir minggu (Minggu), atau akhir bulan.
     *
     * @param  CarbonInterface  $since  Tanggal hitungan terakhir, atau tanggal titip bila belum pernah dihitung.
     */
    public function periodEndAfter(CarbonInterface $since, bool $alreadyCounted): CarbonImmutable
    {
        $from = CarbonImmutable::instance($since)->startOfDay();

        if ($alreadyCounted) {
            $from = $from->addDay();
        }

        return match ($this) {
            self::WetFood => $from,
            self::PackagedFood, self::Farm => $from->endOfWeek(CarbonInterface::SUNDAY)->startOfDay(),
            self::Craft => $from->endOfMonth()->startOfDay(),
        };
    }
}
