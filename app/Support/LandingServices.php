<?php

namespace App\Support;

/**
 * Daftar layanan koperasi yang dipakai bersama oleh menu navigasi, menu mobile,
 * dan section Layanan, agar judul dan tautan anchor tidak berbeda antar tempat.
 */
final class LandingServices
{
    /**
     * @return array<int, array{slug: string, title: string, summary: string, description: string, points?: array<int, string>}>
     */
    public static function all(): array
    {
        return [
            [
                'slug' => 'simpan-pinjam',
                'title' => 'Simpan Pinjam',
                'summary' => 'Simpanan anggota dan pinjaman dengan alur yang transparan.',
                'description' => 'Simpanan dan pinjaman anggota dengan alur pengajuan yang transparan untuk kebutuhan pribadi maupun keluarga ASN.',
                'points' => ['Simpanan anggota', 'Pinjaman untuk kebutuhan pribadi dan keluarga', 'Alur pengajuan yang transparan'],
            ],
            [
                'slug' => 'pengadaan-barang-jasa',
                'title' => 'Pengadaan Barang & Jasa',
                'summary' => 'Pengadaan kebutuhan operasional lewat koperasi.',
                'description' => 'Fasilitasi pengadaan melalui koperasi untuk kebutuhan operasional dan layanan yang mendukung anggota.',
            ],
            [
                'slug' => 'kepemilikan-kendaraan',
                'title' => 'Kepemilikan Kendaraan',
                'summary' => 'Skema kepemilikan kendaraan yang teratur dan terdokumentasi.',
                'description' => 'Skema kepemilikan kendaraan melalui koperasi agar proses lebih teratur dan terdokumentasi.',
            ],
            [
                'slug' => 'cleaning-service',
                'title' => 'Cleaning Service',
                'summary' => 'Layanan kebersihan ruang kerja dan fasilitas.',
                'description' => 'Layanan pendukung cleaning service bagi anggota yang membutuhkan kebersihan ruang kerja atau fasilitas terkait.',
            ],
        ];
    }
}
