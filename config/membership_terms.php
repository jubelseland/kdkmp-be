<?php

/*
|--------------------------------------------------------------------------
| Syarat dan Ketentuan Keanggotaan
|--------------------------------------------------------------------------
|
| Ditampilkan aplikasi mobile saat pendaftaran anggota. Teks ini berlaku untuk
| semua koperasi; nominal simpanan diambil dari jenis simpanan tiap koperasi.
| Naikkan "version" setiap kali isinya berubah.
|
| DRAF SEMENTARA: belum disetujui dinas/koperasi. Setelah disahkan, ganti isinya,
| naikkan versi, dan ubah "is_draft" menjadi false.
|
*/

return [
    'version' => '0.1-draft',

    'is_draft' => true,

    'title' => 'Syarat dan Ketentuan Keanggotaan Koperasi',

    'sections' => [
        [
            'title' => 'Persyaratan Anggota',
            'points' => [
                'Warga Negara Indonesia dan mampu melakukan tindakan hukum.',
                'Keanggotaan bersifat sukarela dan terbuka, serta tidak dapat dipindahtangankan.',
                'Bersedia menerima Anggaran Dasar, Anggaran Rumah Tangga, dan peraturan koperasi.',
                'Mengisi data diri dengan benar serta mengunggah foto KTP dan swafoto.',
                'Keanggotaan berlaku setelah pengajuan disetujui pengelola koperasi.',
            ],
        ],
        [
            'title' => 'Simpanan',
            'points' => [
                'Simpanan Pokok dibayar satu kali saat menjadi anggota dan tidak dapat diambil selama masih menjadi anggota.',
                'Simpanan Wajib dibayar secara berkala dan tidak dapat diambil selama masih menjadi anggota.',
                'Simpanan Sukarela bersifat tidak wajib dan dapat diambil sesuai ketentuan koperasi.',
                'Nominal Simpanan Pokok dan Simpanan Wajib ditetapkan oleh masing-masing koperasi.',
            ],
        ],
        [
            'title' => 'Hak Anggota',
            'points' => [
                'Menghadiri, menyampaikan pendapat, dan memberikan suara dalam Rapat Anggota.',
                'Memilih dan dipilih sebagai pengurus atau pengawas.',
                'Memanfaatkan layanan koperasi dan mendapat perlakuan yang sama dengan anggota lain.',
                'Memperoleh bagian Sisa Hasil Usaha (SHU) sesuai keputusan Rapat Anggota.',
                'Mendapat keterangan mengenai perkembangan koperasi.',
            ],
        ],
        [
            'title' => 'Kewajiban Anggota',
            'points' => [
                'Mematuhi Anggaran Dasar, Anggaran Rumah Tangga, dan keputusan Rapat Anggota.',
                'Membayar simpanan dan angsuran pinjaman tepat waktu.',
                'Berpartisipasi dalam kegiatan usaha koperasi.',
                'Menjaga nama baik dan kebersamaan koperasi.',
            ],
        ],
        [
            'title' => 'Berakhirnya Keanggotaan',
            'points' => [
                'Keanggotaan berakhir karena mengundurkan diri, meninggal dunia, atau diberhentikan.',
                'Pengunduran diri diajukan kepada koperasi dan diproses setelah kewajiban anggota diselesaikan.',
                'Simpanan dikembalikan setelah dikurangi kewajiban yang belum dibayar, sesuai ketentuan koperasi.',
            ],
        ],
        [
            'title' => 'Data Pribadi',
            'points' => [
                'Anggota menyetujui data pribadinya dipakai untuk pendaftaran, pelayanan, dan pelaporan koperasi sesuai ketentuan perundang-undangan.',
            ],
        ],
    ],
];
