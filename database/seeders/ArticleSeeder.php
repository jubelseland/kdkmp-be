<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ArticleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get first cooperative and user
        $cooperative = Cooperative::first();
        $user = User::first();

        if (!$cooperative || !$user) {
            $this->command->error('Please run CooperativeSeeder and UserSeeder first!');
            return;
        }

        $articles = [
            [
                'title' => 'Cara Mengembangkan Usaha Koperasi di Era Digital',
                'category' => 'Tips Koperasi',
                'excerpt' => 'Pelajari strategi efektif untuk mengembangkan koperasi Anda menggunakan teknologi digital dan platform online modern.',
                'content' => '<p>Di era digital saat ini, koperasi perlu beradaptasi dengan teknologi untuk tetap kompetitif. Berikut adalah beberapa strategi yang dapat diterapkan:</p><h2>1. Digitalisasi Layanan</h2><p>Implementasikan sistem digital untuk memudahkan anggota dalam bertransaksi dan mengakses layanan koperasi.</p><h2>2. Pemasaran Online</h2><p>Manfaatkan media sosial dan platform digital untuk mempromosikan produk dan layanan koperasi.</p><h2>3. Edukasi Anggota</h2><p>Berikan pelatihan kepada anggota tentang penggunaan teknologi digital dalam kegiatan koperasi.</p>',
                'is_published' => true,
                'is_featured' => true,
                'published_at' => now()->subDays(1),
            ],
            [
                'title' => 'Panduan Mengelola Simpan Pinjam yang Sehat',
                'category' => 'Keuangan',
                'excerpt' => 'Tips praktis mengelola keuangan koperasi dengan sistem simpan pinjam yang transparan dan menguntungkan semua pihak.',
                'content' => '<p>Sistem simpan pinjam yang sehat adalah kunci kesuksesan koperasi. Berikut panduan lengkapnya:</p><h2>Prinsip Dasar</h2><p>Transparansi, akuntabilitas, dan keadilan harus menjadi fondasi dalam mengelola simpan pinjam.</p><h2>Manajemen Risiko</h2><p>Lakukan analisis kredit yang cermat dan diversifikasi portofolio pinjaman untuk meminimalkan risiko.</p>',
                'is_published' => true,
                'is_featured' => false,
                'published_at' => now()->subDays(3),
            ],
            [
                'title' => 'Membangun Solidaritas Antar Anggota Koperasi',
                'category' => 'Komunitas',
                'excerpt' => 'Strategi membangun komunitas yang solid dan saling mendukung di lingkungan koperasi untuk kesuksesan bersama.',
                'content' => '<p>Solidaritas adalah kekuatan utama koperasi. Berikut cara membangunnya:</p><h2>Kegiatan Bersama</h2><p>Adakan pertemuan rutin dan kegiatan sosial untuk mempererat hubungan antar anggota.</p><h2>Komunikasi Terbuka</h2><p>Ciptakan saluran komunikasi yang efektif untuk menampung aspirasi dan keluhan anggota.</p>',
                'is_published' => true,
                'is_featured' => true,
                'published_at' => now()->subDays(5),
            ],
            [
                'title' => 'Digitalisasi Layanan Koperasi untuk Masa Depan',
                'category' => 'Teknologi',
                'excerpt' => 'Implementasi teknologi digital dalam operasional koperasi untuk meningkatkan efisiensi dan jangkauan layanan kepada anggota.',
                'content' => '<p>Transformasi digital bukan lagi pilihan, tetapi kebutuhan. Berikut langkah-langkahnya:</p><h2>Sistem Informasi Manajemen</h2><p>Implementasikan SIM koperasi untuk mengelola data anggota, transaksi, dan laporan keuangan.</p><h2>Aplikasi Mobile</h2><p>Kembangkan aplikasi mobile untuk memudahkan anggota mengakses layanan kapan saja dan dimana saja.</p>',
                'is_published' => true,
                'is_featured' => false,
                'published_at' => now()->subDays(7),
            ],
            [
                'title' => 'Workshop Keuangan untuk Anggota Koperasi',
                'category' => 'Edukasi',
                'excerpt' => 'Program pelatihan literasi keuangan untuk meningkatkan pemahaman anggota dalam mengelola keuangan pribadi dan usaha.',
                'content' => '<p>Literasi keuangan adalah kunci kesejahteraan anggota. Program workshop kami mencakup:</p><h2>Materi Pelatihan</h2><p>Pengelolaan keuangan pribadi, perencanaan investasi, dan manajemen utang.</p><h2>Metode Pembelajaran</h2><p>Kombinasi teori dan praktik dengan studi kasus nyata dari anggota koperasi.</p>',
                'is_published' => true,
                'is_featured' => false,
                'published_at' => now()->subDays(10),
            ],
            [
                'title' => 'Strategi Pengembangan Usaha Mikro Melalui Koperasi',
                'category' => 'Bisnis',
                'excerpt' => 'Panduan praktis mengembangkan usaha mikro dengan memanfaatkan fasilitas dan jaringan koperasi untuk pertumbuhan berkelanjutan.',
                'content' => '<p>Koperasi dapat menjadi katalis pertumbuhan usaha mikro. Berikut strateginya:</p><h2>Akses Permodalan</h2><p>Manfaatkan fasilitas pinjaman koperasi dengan bunga kompetitif untuk modal usaha.</p><h2>Jaringan Pemasaran</h2><p>Gunakan platform koperasi untuk memasarkan produk ke anggota lain dan masyarakat luas.</p>',
                'is_published' => true,
                'is_featured' => false,
                'published_at' => now()->subDays(12),
            ],
        ];

        foreach ($articles as $articleData) {
            Article::create([
                'cooperative_id' => $cooperative->id,
                'author_id' => $user->id,
                'title' => $articleData['title'],
                'slug' => \Illuminate\Support\Str::slug($articleData['title']),
                'category' => $articleData['category'],
                'excerpt' => $articleData['excerpt'],
                'content' => $articleData['content'],
                'is_published' => $articleData['is_published'],
                'is_featured' => $articleData['is_featured'],
                'published_at' => $articleData['published_at'],
                'views' => rand(100, 5000),
            ]);
        }

        $this->command->info('Articles seeded successfully!');
    }
}
