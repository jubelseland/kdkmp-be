<?php

namespace App\Support;

/**
 * Lirik Mars KORPRI dan waktu mulai tiap baris untuk halaman karaoke.
 * Waktu diambil dari teks yang tampil di video YouTube-nya dan disimpan di resources/data/mars-korpri-waktu.json.
 */
final class LandingMars
{
    /**
     * @return array<int, array<int, string>>
     */
    public static function stanzas(): array
    {
        return [
            [
                'Satukan irama langkahmu',
                'Bersatu tekad menuju ke depan',
                'Berjuang bahu-membahu',
                'Memberikan tenaga tak segan',
            ],
            [
                'Membangun negara yang jaya',
                'Membina bangsa besar sejahtera',
                'Memakai akal dan daya',
                'Membimbing membangun mengemban',
            ],
            [
                'Berdasar Pancasila',
                'Dan Undang-Undang Dasar Empat Lima',
                'Serta dipandukan oleh haluan negara',
                'Kita maju terus',
            ],
            [
                'Di bawah Panji Korpri',
                'Kita mengabdi tanpa pamrih',
                'Di dalam naungan Tuhan Yang Maha Kuasa',
                'Korpri maju terus',
            ],
        ];
    }

    public static function lineCount(): int
    {
        return array_sum(array_map('count', self::stanzas()));
    }

    /**
     * Lagu dinyanyikan dua putaran, jadi waktunya ada dua kali jumlah baris.
     */
    public const ROUNDS = 2;

    /**
     * Waktu mulai (detik) tiap baris pada putaran 1 lalu putaran 2. Null bila belum ada atau jumlahnya tidak cocok.
     *
     * @return array<int, float>|null
     */
    public static function timings(): ?array
    {
        $path = self::path();
        if (! is_file($path)) {
            return null;
        }

        $times = json_decode((string) file_get_contents($path), true);

        return is_array($times) && count($times) === self::lineCount() * self::ROUNDS ? array_map('floatval', $times) : null;
    }

    public static function path(): string
    {
        return resource_path('data/mars-korpri-waktu.json');
    }
}
