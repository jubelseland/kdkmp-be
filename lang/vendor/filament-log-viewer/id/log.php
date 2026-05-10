<?php

declare(strict_types=1);

return [
    'placeholder' => 'Tidak ada',
    'navigation' => [
        'title' => 'Log Aplikasi',
        'heading' => 'Tabel Log Aplikasi',
        'subheading' => 'Daftar entri log aplikasi untuk lingkungan ini.',
        'group' => 'Log & Aktivitas',
        'label' => 'Log Aplikasi',
    ],
    'table' => [
        'columns' => [
            'log_level' => 'Level',
            'env' => 'Lingkungan',
            'file' => 'Berkas',
            'message' => 'Ringkasan',
            'date' => 'Waktu',
        ],
        'filters' => [
            'env' => [
                'label' => 'Lingkungan',
                'indicator' => 'Disaring menurut lingkungan',
            ],
            'file' => [
                'label' => 'Berkas',
                'indicator' => 'Disaring menurut berkas',
            ],
            'date' => [
                'label' => 'Tanggal',
                'indicator' => 'Disaring menurut tanggal',
                'from' => 'Dari',
                'until' => 'Sampai',
            ],
            'date_range' => [
                'label' => 'Rentang tanggal',
                'indicator' => 'Disaring menurut rentang tanggal',
            ],
            'indicators' => [
                'logs_from_to' => 'Log dari :from sampai :until',
                'logs_from' => 'Log dari :from',
                'logs_until' => 'Log sampai :until',
            ],
        ],
        'actions' => [
            'view' => [
                'label' => 'Lihat',
                'heading' => 'Log eror',
            ],
            'read' => [
                'label' => 'Baca email',
                'subject' => 'Subjek',
                'mail_log' => 'Log email',
                'sent_date' => 'Tanggal kirim',
            ],
            'refresh' => [
                'label' => 'Muat ulang',
            ],
            'clear' => [
                'label' => 'Bersihkan log',
                'success' => 'Semua log telah dihapus.',
            ],
        ],
    ],
    'schema' => [
        'error-log' => [
            'stack' => 'Stack trace',
        ],
        'json-log' => [
            'context' => 'Konteks',
        ],
    ],
    'mail' => [
        'sender' => [
            'label' => 'Pengirim',
            'name' => 'Nama',
            'email' => 'Email',
        ],
        'receiver' => [
            'label' => 'Penerima',
            'name' => 'Nama',
            'email' => 'Email',
        ],
        'content' => 'Isi',
        'plain' => 'Teks polos',
        'html' => 'HTML',
    ],
    'levels' => [
        'all' => 'Semua log',
        'alert' => 'Alert',
        'critical' => 'Kritis',
        'debug' => 'Debug',
        'emergency' => 'Darurat',
        'error' => 'Eror',
        'info' => 'Info',
        'notice' => 'Pemberitahuan',
        'warning' => 'Peringatan',
        'mail' => 'Email',
    ],
];
