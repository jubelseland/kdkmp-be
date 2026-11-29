<?php

/*
 * Melengkapi terjemahan Bahasa Indonesia paket mradder/filament-logger.
 * Hanya berisi kunci yang belum disediakan paket; sisanya tetap diambil dari paket.
 */

return [
    'nav' => [
        'export_presets' => [
            'label' => 'Preset Ekspor',
        ],
    ],

    'resource' => [
        'label' => [
            'export_preset' => 'Preset ekspor',
            'export_presets' => 'Preset ekspor',
            'search' => 'Cari',
            'properties_hint' => 'Bisa berupa kunci atau nilai',
            'old_attributes' => 'Atribut atau nilai lama: ',
            'new_attributes' => 'Atribut atau nilai baru: ',
            'changes' => 'Perubahan',
            'risk' => 'Risiko',
            'date_preset' => 'Rentang waktu',
        ],
        'placeholder' => [
            'search' => 'Cari deskripsi, subjek, pengguna, atau tag',
        ],
    ],

    'risk' => [
        'high' => 'Tinggi',
        'medium' => 'Sedang',
        'low' => 'Rendah',
    ],

    'action' => [
        'playbooks' => 'Panduan Tinjauan',
        'export' => 'Ekspor',
        'export_csv' => 'Ekspor CSV',
        'export_json' => 'Ekspor JSON',
        'export_csv_preset' => 'Ekspor CSV (preset)',
        'export_json_preset' => 'Ekspor JSON (preset)',
        'save_export_preset' => 'Simpan preset ekspor',
    ],

    'field' => [
        'preset' => 'Preset',
        'key' => 'Kunci',
        'label' => 'Label',
        'icon' => 'Ikon',
        'columns' => 'Kolom',
        'created' => 'Dibuat',
    ],

    'log' => [
        'description' => ':model :event',
        'description_by' => ':description oleh :user',
    ],

    'export' => [
        'queued_title' => 'Ekspor masuk antrean',
        'queued_body' => 'Berkas ekspor sedang dibuat. Anda akan diberi tahu saat sudah siap.',
        'ready_title' => 'Ekspor catatan aktivitas sudah siap',
        'ready_body' => ':rows baris diekspor.',
        'failed_title' => 'Ekspor catatan aktivitas gagal',
        'failed_body' => 'Berkas ekspor tidak dapat dibuat. Periksa log aplikasi untuk rinciannya.',
        'download' => 'Unduh',
    ],

    'widget' => [
        'overview' => [
            'heading' => 'Ringkasan Aktivitas',
            'total' => 'Total Aktivitas',
            'total_description' => ':days hari terakhir',
            'high_risk' => 'Risiko Tinggi',
            'high_risk_description' => 'Tindakan berisiko tinggi',
            'failed_logins' => 'Gagal Masuk',
            'failed_logins_description' => 'Percobaan masuk yang gagal',
            'unique_actors' => 'Pengguna Aktif',
            'unique_actors_description' => 'Pelaku berbeda yang tercatat',
        ],
        'trend' => [
            'heading' => 'Tren Aktivitas',
        ],
        'high_risk' => [
            'heading' => 'Tindakan Berisiko Tinggi',
        ],
        'top_events' => [
            'heading' => 'Kegiatan Terbanyak',
        ],
        'top_users' => [
            'heading' => 'Pengguna Paling Aktif',
        ],
    ],
];
