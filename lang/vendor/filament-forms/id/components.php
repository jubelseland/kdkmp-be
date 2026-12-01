<?php

/*
 * Melengkapi terjemahan Bahasa Indonesia komponen formulir Filament yang belum tersedia di paketnya.
 */

return [
    'builder' => [
        'reordering' => [
            'item' => 'Blok',
            'position' => ':label, posisi :position dari :count',
            'moved' => ':label dipindah ke posisi :position dari :count',
        ],
        'block_picker' => [
            'no_search_results_message' => 'Tidak ada blok yang cocok dengan pencarian Anda.',
            'search_prompt' => 'Cari blok',
        ],
    ],

    'checkbox_list' => [
        'required_description' => 'Pilih minimal satu opsi.',
    ],

    'color_picker' => [
        'panel_label' => 'Pemilih warna',
    ],

    'date_time_picker' => [
        'month_select' => ['label' => 'Bulan'],
        'year_input' => ['label' => 'Tahun'],
        'hour_input' => ['label' => 'Jam'],
        'minute_input' => ['label' => 'Menit'],
        'second_input' => ['label' => 'Detik'],
    ],

    'file_upload' => [
        'placeholder' => 'Belum ada berkas yang diunggah',
        'actions' => [
            'download' => ['label' => 'Unduh'],
            'open' => ['label' => 'Buka di tab baru'],
        ],
        'editor' => [
            'label' => 'Penyunting gambar',
        ],
    ],

    'js_field' => [
        'failed_to_load' => 'Isian ini gagal dimuat. Muat ulang halaman untuk mencoba lagi.',
    ],

    'key_value' => [
        'actions' => [
            'move_down' => ['label' => 'Pindah ke bawah'],
            'move_up' => ['label' => 'Pindah ke atas'],
        ],
        'columns' => [
            'actions' => ['label' => 'Aksi'],
            'reorder' => ['label' => 'Urutkan ulang'],
        ],
        'reordering' => [
            'row' => 'Baris',
            'position' => ':label, posisi :position dari :count',
            'moved' => ':label dipindah ke posisi :position dari :count',
        ],
    ],

    'repeater' => [
        'reordering' => [
            'item' => 'Item',
            'position' => ':label, posisi :position dari :count',
            'moved' => ':label dipindah ke posisi :position dari :count',
        ],
        'columns' => [
            'actions' => ['label' => 'Aksi'],
            'reorder' => ['label' => 'Urutkan ulang'],
        ],
    ],

    'rich_editor' => [
        'actions' => [
            'close_panel' => ['label' => 'Tutup panel'],
        ],
        'custom_blocks' => [
            'actions' => [
                'delete' => ['label' => 'Hapus blok'],
                'edit' => ['label' => 'Ubah blok'],
            ],
            'no_search_results_message' => 'Tidak ada blok yang cocok dengan pencarian Anda.',
            'search_label' => 'Cari blok',
            'search_prompt' => 'Cari blok',
        ],
        'toolbar' => [
            'label' => 'Bilah alat penyunting',
        ],
    ],

    'select' => [
        'no_options_message' => 'Tidak ada opsi yang tersedia.',
        'actions' => [
            'clear' => ['label' => 'Hapus pilihan'],
            'remove_option' => ['label' => 'Hapus :label'],
        ],
        'error_message' => 'Opsi gagal dimuat. Silakan coba lagi.',
        'required_description' => 'Pilih satu opsi.',
        'search_label' => 'Cari',
    ],

    'tags_input' => [
        'tag_added' => 'Ditambahkan: :tag',
        'tag_removed' => 'Dihapus: :tag',
    ],

    'toggle_buttons' => [
        'required_description' => 'Pilih minimal satu opsi.',
    ],
];
