<?php

return [

    'checklist' => [
        'mark_done' => 'Tandai selesai',
        'start_tour' => 'Mulai panduan',
        'go' => 'Buka',
        'skip' => 'Lewati',
        'close' => 'Tutup',
        'dismiss' => 'Sembunyikan',
        'done' => 'Selesai',
        'completed_title' => 'Semua sudah siap',
        'completed_description' => 'Semua langkah sudah selesai. Selamat bekerja.',
        'footer_note' => 'Anda bisa melanjutkannya nanti.',
    ],

    'welcome' => [
        'begin' => 'Mulai',
        'later' => 'Nanti saja',
        'never' => 'Jangan tampilkan lagi',
        'steps' => '{0}Belum ada langkah|{1}1 langkah, sesuai waktu Anda|[2,*]:count langkah, sesuai waktu Anda',
        'back' => 'Aktifkan panduan lagi',
        'off' => 'Anda mematikan panduan. Daftar periksa dan lingkaran progres disembunyikan, tetapi halaman ini tetap ada.',
    ],

    'tour' => [
        'blocked' => 'Layar belum berpindah. Bila ada isian wajib, lengkapi lalu tekan Lanjut lagi; panduan akan mengikuti.',
        'start' => 'Lihat panduan',
        'choose' => 'Panduan mana yang ingin dilihat?',
        'begin' => 'Mulai',
        'waiting' => 'Menunggu bagian ini muncul di halaman. Lanjutkan mengisi formulir, panduan akan mengikuti.',
        'skip' => 'Lewati',
        'previous' => 'Kembali',
        'next' => 'Lanjut',
        'finish' => 'Selesai',
    ],

    'page' => [
        'collapse' => 'Ciutkan panduan ini',
        'expand' => 'Buka panduan ini',
        'meta' => [
            'completed' => ':count dari :total selesai',
            'remaining' => '{1}1 tersisa|[2,*]:count tersisa',
            'skipped' => '{1}1 dilewati|[2,*]:count dilewati',
        ],
        'open_image' => 'Buka gambar: :title',
        'title' => 'Persiapan',
        'subheading' => 'Posisi Anda sekarang dan apa yang tersisa.',
        'next' => 'Berikutnya',
        'hidden' => 'Disembunyikan',
        'restore' => 'Tampilkan lagi',
        'undo' => 'Batalkan',
        'replay_tour' => 'Lihat lagi',
        'replay_video' => 'Tonton lagi',
        'open_again' => 'Buka lagi',
        'restart' => 'Mulai ulang',
        'restarted' => 'Panduan dimulai ulang',
        'restarted_reinstated' => ':count langkah langsung selesai lagi karena pekerjaannya memang sudah dilakukan.',
        'restart_confirm' => 'Mulai ulang panduan ini? Centang, langkah yang dilewati, dan tontonan akan dihapus.',
        'restart_note' => 'Langkah yang selesai otomatis akan langsung selesai lagi karena mengikuti data aplikasi, bukan tombol ini.',

        'stats' => [
            'completed' => 'Selesai',
            'remaining' => 'Tersisa',
            'skipped' => 'Dilewati',
        ],

        'status' => [
            'completed' => 'Selesai',
            'skipped' => 'Dilewati',
            'next' => 'Berikutnya',
            'pending' => 'Belum',
        ],

        'completed_at' => 'Selesai :time',
        'tour_progress' => 'Tahap :reached dari :total',
        'awaiting_condition' => 'Selesai otomatis',
        'empty_title' => 'Tidak ada panduan',
        'empty_description' => 'Belum ada panduan untuk Anda saat ini.',
    ],

    'media' => [
        'watch' => 'Tonton',
        'resume' => 'Lanjutkan',
        'watched' => 'ditonton',
    ],

    'enums' => [

        'condition_type' => [
            'aggregate' => [
                'label' => 'Menghitung data miliknya',
                'description' => 'Anggota, simpanan, produk, dan lainnya. "Minimal satu anggota."',
            ],
            'attribute' => [
                'label' => 'Menanyakan data pengguna',
                'description' => 'Kolom pada pengguna itu sendiri. "Email sudah terverifikasi."',
            ],
        ],

        'condition_operator' => [
            'equals' => 'sama dengan',
            'not_equals' => 'tidak sama dengan',
            'greater_than' => 'lebih dari',
            'greater_than_or_equal' => 'minimal',
            'less_than' => 'kurang dari',
            'less_than_or_equal' => 'maksimal',
            'contains' => 'mengandung',
            'is_set' => 'terisi',
            'is_empty' => 'kosong',
        ],

        'step_type' => [
            'task' => 'Tugas',
            'tour' => 'Panduan',
        ],

        'media_type' => [
            'none' => 'Tidak ada',
            'image' => 'Gambar',
            'video' => 'Video',
        ],

        'media_source' => [
            'upload' => [
                'label' => 'Unggah',
                'description' => 'Disimpan di disk yang dikonfigurasi (S3, R2, lokal).',
            ],
            'url' => [
                'label' => 'URL langsung',
                'description' => 'Berkas yang disimpan di tempat lain.',
            ],
            'youtube' => [
                'label' => 'YouTube',
                'description' => 'Durasi tontonan tercatat.',
            ],
            'vimeo' => [
                'label' => 'Vimeo',
                'description' => 'Durasi tontonan tercatat.',
            ],
            'embed' => [
                'label' => 'Penyedia lain (iframe)',
                'description' => 'Bisa diputar, tetapi durasi tontonan tidak tercatat.',
            ],
        ],

        'modal_position' => [
            'center' => 'Tengah',
            'top' => 'Atas',
            'bottom' => 'Bawah',
            'top-left' => 'Kiri atas',
            'top-right' => 'Kanan atas',
            'bottom-left' => 'Kiri bawah',
            'bottom-right' => 'Kanan bawah',
        ],

        'completion_mode' => [
            'manual' => [
                'label' => 'Manual',
                'description' => 'Pengguna mencentangnya sendiri.',
            ],
            'condition' => [
                'label' => 'Kondisi',
                'description' => 'Selesai otomatis saat pemeriksaan terdaftar terpenuhi.',
            ],
            'visit' => [
                'label' => 'Kunjungan halaman',
                'description' => 'Selesai saat pengguna membuka URL tertentu.',
            ],
            'video' => [
                'label' => 'Menonton video',
                'description' => 'Selesai setelah sebagian besar video langkah ditonton.',
            ],
            'programmatic' => [
                'label' => 'Lewat kode',
                'description' => 'Hanya kode aplikasi yang menyelesaikannya.',
            ],
        ],
    ],

    'resource' => [
        'singular' => 'Panduan',
        'plural' => 'Panduan Onboarding',
        'all_panels' => 'Semua panel',

        'placeholders' => [
            'flow_title' => 'Persiapan …',
            'flow_description' => 'Satu kalimat tentang manfaatnya bagi pengguna.',
            'step_title' => 'Tambahkan anggota pertama',
            'step_description' => 'Satu atau dua kalimat. Jelaskan alasannya, bukan hanya caranya.',
        ],

        'no_steps_warning' => 'Panduan ini belum punya langkah, jadi tidak tampil untuk siapa pun.',

        'empty' => [
            'heading' => 'Belum ada panduan',
            'description' => 'Panduan adalah daftar periksa yang dijalani pengguna. Buat satu, lalu tambahkan langkahnya.',
        ],

        'sections' => [
            'overview' => 'Ringkasan',
            'publishing_description' => 'Siapa yang melihat panduan ini, di mana, dan urutannya.',
            'appearance_description' => 'Cara panduan ditampilkan di daftar periksa.',
            'content_description' => 'Teks yang dibaca pengguna, untuk setiap bahasa.',
            'publishing' => 'Penayangan',
            'appearance' => 'Tampilan',
            'rules' => 'Aturan',
            'destination' => 'Tujuan',
            'destination_description' => 'Ke mana tombol mengarahkan pengguna. Pilih halaman panel; URL hanya cadangan.',
            'content' => 'Konten',
            'settings' => 'Pengaturan',
            'behaviour' => 'Perilaku',
            'media' => 'Media',
            'media_description' => 'Gambar atau video yang dibuka dalam modal di atas panel.',
            'tour' => 'Panduan',
            'tour_description' => 'Elemen yang disorot panduan ini, berurutan.',
        ],

        'steps' => [
            'title' => 'Langkah',
            'empty_heading' => 'Belum ada langkah',
            'empty_description' => 'Tambahkan langkah pertama. Tanpa langkah, panduan ini tidak tampil untuk siapa pun.',
        ],

        'fields' => [
            'title' => 'Judul',
            'description' => 'Deskripsi',
            'key' => 'Kunci',
            'key_helper' => 'Dipakai di kode. Tidak bisa diubah tanpa merusak progres yang sudah ada.',
            'step_key_helper' => 'Unik dalam satu panduan. Dipakai oleh Onboarding::for($user)->complete(...).',
            'panel' => 'Panel',
            'panel_helper' => 'Kosongkan agar tampil di semua panel.',
            'icon' => 'Ikon',
            'color' => 'Warna',
            'sort_order' => 'Urutan',
            'is_active' => 'Aktif',
            'is_dismissible' => 'Bisa disembunyikan',
            'is_dismissible_helper' => 'Pengguna boleh menyembunyikan daftar periksa selamanya.',
            'steps' => 'Langkah',
            'updated_at' => 'Diperbarui',
            'type' => 'Jenis',
            'completion_mode' => 'Selesai dengan',
            'condition' => 'Kondisi',
            'condition_helper' => 'Didaftarkan oleh aplikasi. Langkah yang sudah terpenuhi langsung selesai.',
            'condition_none' => 'Belum ada kondisi. Buat di Onboarding → Kondisi (atau jalankan php artisan make:onboarding-condition), lalu akan muncul di sini.',
            'visit_url' => 'URL',
            'visit_url_helper' => 'Mendukung wildcard *: /koperasi/*/members/create',
            'cta_label' => 'Label tombol',
            'cta_url' => 'URL khusus',
            'cta_url_helper' => 'Hanya bila tujuan tidak ada di daftar. {tenant} diisi otomatis.',
            'cta_route' => 'Tujuan',
            'cta_route_helper' => 'Halaman panel. Lebih disarankan daripada URL karena tetap berfungsi bila slug berubah.',
            'is_required' => 'Wajib',
            'is_required_helper' => 'Langkah opsional boleh dilewati.',
            'visibility' => 'Tampil bila',
            'visibility_helper' => 'Hanya tampil bagi yang memenuhi kondisi ini. Pakai untuk membatasi langkah sesuai fitur.',
            'visibility_everyone' => 'Semua orang',

            'media_type' => 'Media',
            'media_source' => 'Sumber',
            'media_file' => 'Berkas',
            'media_url' => 'URL',
            'media_url_helper' => 'Tempel tautan apa adanya: tautan watch, share, atau shorts bisa dipakai.',
            'media_caption' => 'Keterangan',
            'modal_position' => 'Posisi modal',
            'modal_position_helper' => 'Modal di pojok membuat halaman di belakangnya tetap bisa dipakai.',
            'modal_position_default' => 'Bawaan panel',
            'video_threshold' => 'Dianggap ditonton pada',
            'video_threshold_helper' => 'Persentase yang menyelesaikan langkah bila selesai dengan menonton.',
            'is_active_helper' => 'Panduan nonaktif hilang dari semua panel.',
            'sort_order_helper' => 'Angka kecil tampil lebih dulu.',
            'type_helper' => 'Tugas dikerjakan; panduan dijalani.',
            'completion_mode_helper' => 'Apa yang menandai langkah ini selesai.',
        ],

        'tour' => [
            'optional' => 'Lewati bila tidak ada',
            'optional_helper' => 'Untuk elemen yang mungkin belum ada, misalnya tabel kosong atau grafik tanpa data. Panduan lanjut tanpa menunggu.',
            'advance' => 'Lanjutkan dengan',
            'advance_helper' => 'Kontrol yang membawa aplikasi ke tahap ini, misalnya tombol lanjut wizard atau tab. Diklik saat pengguna lanjut dan elemennya belum tampil.',
            'add' => 'Tambah tahap',
            'target' => 'Yang disorot',
            'target_helper' => 'Dibaca dari panel: isian formulir halaman ini, tombolnya, tabelnya. Sebagian formulir tidak bisa dibaca dari luar; gunakan selektor CSS untuk itu.',
            'targets' => [
                'on_this_page' => 'Di halaman ini',
                'widgets' => 'Widget',
                'advanced' => 'Lanjutan',
                'custom' => 'Selektor CSS sendiri…',
                'table' => 'Tabel',
                'search' => 'Kotak pencarian',
                'submit' => 'Tombol simpan',
                'column' => 'Kolom: :label',
                'new_record' => 'Tombol "Tambah :label"',
            ],
            'selector' => 'Selektor CSS',
            'selector_helper' => 'Elemen yang disorot, mis. [data-onboarding="tambah-anggota"]. Kosongkan bila memilih widget.',
            'widget' => 'Widget',
            'widget_helper' => 'Widget panel. Ditemukan otomatis di halaman, tanpa selektor.',
            'placement' => 'Posisi',
            'placements' => [
                'auto' => 'Otomatis',
                'top' => 'Di atas',
                'bottom' => 'Di bawah',
            ],
            'route' => 'Halaman',
            'route_helper' => 'Hanya bila tahap ini ada di halaman lain. Panduan akan pindah ke sana lalu melanjutkan.',
            'url' => 'URL khusus',
            'url_helper' => 'Hanya bila halaman tidak ada di daftar.',
            'body' => 'Teks',
            'visibility' => 'Tampil bila',
            'visibility_helper' => 'Kosongkan agar tahap ini tampil untuk semua. Tahap yang menunjuk fitur yang tidak tersedia akan menyorot ruang kosong.',
        ],

        'targets' => [
            'resources' => 'Resource',
            'pages' => 'Halaman',
            'tenant_profile' => 'Profil koperasi',
            'page_names' => [
                'index' => 'daftar',
                'create' => 'tambah',
            ],
        ],
    ],

    'conditions' => [
        'singular' => 'Kondisi',
        'plural' => 'Kondisi',
        'subheading' => 'Pertanyaan yang bisa diajukan langkah tentang pengguna, ditulis di sini tanpa kode.',
        'at_least' => 'minimal :count',

        'sections' => [
            'question' => 'Pertanyaan',
            'question_description' => 'Apa yang harus benar agar langkah dianggap selesai.',
            'naming' => 'Nama',
            'naming_description' => 'Nama yang dipilih penulis langkah dari daftar.',
        ],

        'fields' => [
            'type' => 'Yang ditanyakan',
            'model' => 'Yang dihitung',
            'model_helper' => 'Data yang harus dimiliki: anggota, simpanan, produk.',
            'minimum' => 'Minimal',
            'minimum_helper' => 'Berapa banyak. Hampir selalu satu.',
            'subject_column' => 'Milik pengguna melalui',
            'subject_column_helper' => 'Kolom yang menyimpan id pengguna yang sedang di-onboard.',
            'scope_column' => 'Dan milik koperasi melalui',
            'scope_column_helper' => 'Hanya bila model terikat ke koperasi. Kosongkan bila tidak.',
            'scope_column_none' => 'Tidak terikat ke koperasi',
            'filters' => 'Hanya yang…',
            'filters_helper' => 'Opsional. Tanpa aturan, semua dihitung.',
            'filters_attribute' => 'Benar bila…',
            'filters_attribute_helper' => 'Semua aturan harus terpenuhi.',
            'add_filter' => 'Tambah aturan',
            'column' => 'Kolom',
            'operator' => 'Bila',
            'value' => 'Nilai',
            'label' => 'Nama',
            'label_helper' => 'Nama yang tampil di editor langkah.',
            'key_helper' => 'Cara langkah merujuknya. Tidak bisa diubah setelah dipakai langkah.',
            'key_taken' => 'Kunci [:key] sudah dipakai kondisi yang terdaftar di kode.',
            'is_active_helper' => 'Kondisi nonaktif tidak pernah terpenuhi.',
            'question' => 'Menanyakan',
        ],

        'placeholders' => [
            'label' => 'Sudah menambahkan anggota',
        ],

        'empty' => [
            'heading' => 'Belum ada kondisi',
            'description' => 'Kondisi membuat langkah selesai sendiri, termasuk bagi yang sudah melakukannya sejak lama. Buat di sini, atau jalankan php artisan make:onboarding-condition untuk pertanyaan yang tidak bisa dijawab formulir.',
        ],
    ],

];
