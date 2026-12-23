<?php

namespace App\Support;

/**
 * Bagan organisasi untuk halaman Struktur Organisasi. Sementara ditulis langsung di sini;
 * ganti `name` dengan nama pengurus resmi setelah data dikonfirmasi.
 */
final class LandingOrganization
{
    /**
     * @return array{name: string, role: string, emblem?: bool, children?: array<int, array<string, mixed>>}
     */
    public static function tree(): array
    {
        return [
            'name' => 'Rapat Anggota',
            'role' => 'Kekuasaan tertinggi koperasi',
            'emblem' => true,
            'children' => [
                [
                    'name' => 'Nama Ketua Pengawas',
                    'role' => 'Ketua Pengawas',
                ],
                [
                    'name' => 'Nama Ketua Pengurus',
                    'role' => 'Ketua Pengurus',
                    'children' => [
                        ['name' => 'Nama Sekretaris', 'role' => 'Sekretaris'],
                        ['name' => 'Nama Bendahara', 'role' => 'Bendahara'],
                        [
                            'name' => 'Nama Manajer',
                            'role' => 'Manajer Usaha',
                            'children' => [
                                ['name' => 'Nama Pengelola', 'role' => 'Unit Simpan Pinjam'],
                                ['name' => 'Nama Pengelola', 'role' => 'Unit Pengadaan Barang & Jasa'],
                                ['name' => 'Nama Pengelola', 'role' => 'Unit Kepemilikan Kendaraan'],
                                ['name' => 'Nama Pengelola', 'role' => 'Unit Cleaning Service'],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
