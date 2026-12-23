<?php

namespace App\Support;

/**
 * Halaman di bawah menu "Tentang Kami". Dipakai bersama oleh navbar, menu mobile, dan footer.
 */
final class LandingAbout
{
    /**
     * @return array<int, array{title: string, summary: string, route: string}>
     */
    public static function pages(): array
    {
        return [
            [
                'title' => 'Profil, Visi & Misi',
                'summary' => 'Mengenal koperasi, arah, dan legalitasnya.',
                'route' => 'tentang',
            ],
            [
                'title' => 'Struktur Organisasi',
                'summary' => 'Pengawas, pengurus, dan pengelola unit usaha.',
                'route' => 'tentang.struktur',
            ],
            [
                'title' => 'Mars KORPRI',
                'summary' => 'Putar lagunya dan ikuti liriknya.',
                'route' => 'tentang.mars',
            ],
        ];
    }
}
