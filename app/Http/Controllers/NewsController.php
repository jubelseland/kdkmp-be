<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class NewsController extends Controller
{
  /**
   * Display a listing of news/articles.
   */
  public function index(Request $request)
  {
    // Data artikel (nantinya bisa dari database)
    $allArticles = [
      [
        'image' => 'https://images.unsplash.com/photo-1554224155-8d04cb21cd6c?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-11-01',
        'date_display' => '1 Nov 2024',
        'category' => 'Tips Koperasi',
        'title' => 'Cara Mengembangkan Usaha Koperasi di Era Digital',
        'excerpt' => 'Pelajari strategi efektif untuk mengembangkan koperasi Anda menggunakan teknologi digital dan platform online modern.',
        'author_name' => 'Ahmad Santoso',
        'author_role' => 'Manager Koperasi',
        'author_image' => 'https://images.unsplash.com/photo-1519244703995-f4e0f30006d5?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 1245,
        'link' => '#'
      ],
      [
        'image' => 'https://images.unsplash.com/photo-1554224154-26032ffc0d07?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-10-28',
        'date_display' => '28 Okt 2024',
        'category' => 'Keuangan',
        'title' => 'Panduan Mengelola Simpan Pinjam yang Sehat',
        'excerpt' => 'Tips praktis mengelola keuangan koperasi dengan sistem simpan pinjam yang transparan dan menguntungkan semua pihak.',
        'author_name' => 'Siti Rahayu',
        'author_role' => 'Bendahara Koperasi',
        'author_image' => 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 892,
        'link' => '#'
      ],
      [
        'image' => 'https://images.unsplash.com/photo-1522071820081-009f0129c71c?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-10-20',
        'date_display' => '20 Okt 2024',
        'category' => 'Komunitas',
        'title' => 'Membangun Solidaritas Antar Anggota Koperasi',
        'excerpt' => 'Strategi membangun komunitas yang solid dan saling mendukung di lingkungan koperasi untuk kesuksesan bersama.',
        'author_name' => 'Budi Prasetyo',
        'author_role' => 'Ketua Koperasi',
        'author_image' => 'https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 2341,
        'link' => '#'
      ],
      [
        'image' => 'https://images.unsplash.com/photo-1556761175-b413da4baf72?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-10-15',
        'date_display' => '15 Okt 2024',
        'category' => 'Teknologi',
        'title' => 'Digitalisasi Layanan Koperasi untuk Masa Depan',
        'excerpt' => 'Implementasi teknologi digital dalam operasional koperasi untuk meningkatkan efisiensi dan jangkauan layanan kepada anggota.',
        'author_name' => 'Rina Kusuma',
        'author_role' => 'IT Manager',
        'author_image' => 'https://images.unsplash.com/photo-1438761681033-6461ffad8d80?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 1567,
        'link' => '#'
      ],
      [
        'image' => 'https://images.unsplash.com/photo-1573164713714-d95e436ab8d6?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-10-10',
        'date_display' => '10 Okt 2024',
        'category' => 'Edukasi',
        'title' => 'Workshop Keuangan untuk Anggota Koperasi',
        'excerpt' => 'Program pelatihan literasi keuangan untuk meningkatkan pemahaman anggota dalam mengelola keuangan pribadi dan usaha.',
        'author_name' => 'Dedi Firmansyah',
        'author_role' => 'Fasilitator',
        'author_image' => 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 3102,
        'link' => '#'
      ],
      [
        'image' => 'https://images.unsplash.com/photo-1542744173-8e7e53415bb0?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-10-05',
        'date_display' => '5 Okt 2024',
        'category' => 'Bisnis',
        'title' => 'Strategi Pengembangan Usaha Mikro Melalui Koperasi',
        'excerpt' => 'Panduan praktis mengembangkan usaha mikro dengan memanfaatkan fasilitas dan jaringan koperasi untuk pertumbuhan berkelanjutan.',
        'author_name' => 'Hendra Wijaya',
        'author_role' => 'Business Consultant',
        'author_image' => 'https://images.unsplash.com/photo-1519244703995-f4e0f30006d5?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 1876,
        'link' => '#'
      ],
      [
        'image' => 'https://images.unsplash.com/photo-1551836022-d5d88e9218df?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-09-30',
        'date_display' => '30 Sep 2024',
        'category' => 'Tips Koperasi',
        'title' => 'Meningkatkan Partisipasi Anggota dalam Rapat Tahunan',
        'excerpt' => 'Cara efektif meningkatkan kehadiran dan keterlibatan anggota dalam rapat anggota tahunan koperasi.',
        'author_name' => 'Lina Marlina',
        'author_role' => 'Sekretaris Koperasi',
        'author_image' => 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 1432,
        'link' => '#'
      ],
      [
        'image' => 'https://images.unsplash.com/photo-1559526324-593bc073d938?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-09-25',
        'date_display' => '25 Sep 2024',
        'category' => 'Keuangan',
        'title' => 'Tips Mengajukan Pinjaman Koperasi yang Bijak',
        'excerpt' => 'Panduan lengkap mengajukan pinjaman di koperasi dengan mempertimbangkan kemampuan finansial dan kebutuhan.',
        'author_name' => 'Agus Hermawan',
        'author_role' => 'Financial Advisor',
        'author_image' => 'https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 2198,
        'link' => '#'
      ],
      [
        'image' => 'https://images.unsplash.com/photo-1552664730-d307ca884978?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-09-20',
        'date_display' => '20 Sep 2024',
        'category' => 'Komunitas',
        'title' => 'Program CSR Koperasi untuk Masyarakat Sekitar',
        'excerpt' => 'Berbagai program tanggung jawab sosial koperasi yang memberikan dampak positif bagi komunitas lokal.',
        'author_name' => 'Maya Sari',
        'author_role' => 'Community Manager',
        'author_image' => 'https://images.unsplash.com/photo-1438761681033-6461ffad8d80?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 987,
        'link' => '#'
      ],
      [
        'image' => 'https://images.unsplash.com/photo-1600880292203-757bb62b4baf?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-09-15',
        'date_display' => '15 Sep 2024',
        'category' => 'Teknologi',
        'title' => 'Aplikasi Mobile untuk Kemudahan Transaksi Koperasi',
        'excerpt' => 'Pengenalan aplikasi mobile koperasi yang memudahkan anggota melakukan transaksi kapan saja dan dimana saja.',
        'author_name' => 'Rizki Ramadan',
        'author_role' => 'Mobile Developer',
        'author_image' => 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 2567,
        'link' => '#'
      ],
      [
        'image' => 'https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-09-10',
        'date_display' => '10 Sep 2024',
        'category' => 'Edukasi',
        'title' => 'Pelatihan Kepemimpinan untuk Pengurus Koperasi',
        'excerpt' => 'Program pengembangan kapasitas pengurus koperasi dalam kepemimpinan dan manajemen organisasi.',
        'author_name' => 'Dwi Handoko',
        'author_role' => 'Leadership Coach',
        'author_image' => 'https://images.unsplash.com/photo-1519244703995-f4e0f30006d5?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 1654,
        'link' => '#'
      ],
      [
        'image' => 'https://images.unsplash.com/photo-1551836022-4c4c79ecde51?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
        'date' => '2024-09-05',
        'date_display' => '5 Sep 2024',
        'category' => 'Bisnis',
        'title' => 'Koperasi Konsumen: Hemat Belanja Kebutuhan Sehari-hari',
        'excerpt' => 'Manfaat menjadi anggota koperasi konsumen untuk mendapatkan harga terbaik dalam berbelanja kebutuhan harian.',
        'author_name' => 'Fitri Handayani',
        'author_role' => 'Retail Manager',
        'author_image' => 'https://images.unsplash.com/photo-1438761681033-6461ffad8d80?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
        'views' => 3421,
        'link' => '#'
      ],
    ];

    // Pagination settings
    $perPage = 6;
    $page = $request->input('page', 1);
    $offset = ($page - 1) * $perPage;

    // Create paginator
    $articles = new LengthAwarePaginator(
      array_slice($allArticles, $offset, $perPage),
      count($allArticles),
      $perPage,
      $page,
      ['path' => $request->url(), 'query' => $request->query()]
    );

    return view('pages.news.index', compact('articles'));
  }
}
