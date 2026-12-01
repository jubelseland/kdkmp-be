<?php

/*
 * Melengkapi terjemahan Bahasa Indonesia tabel Filament yang belum tersedia di paketnya.
 */

return [
    'loading' => 'Memuat...',
    'result_count' => '{0} Tidak ada hasil|{1} :count hasil|[2,*] :count hasil',

    'column_manager' => [
        'position' => 'Posisi :position dari :count.',
        'position_in_group' => 'Posisi :position dari :count di :group.',
        'reordered' => ':column dipindah ke posisi :position dari :count.',
        'reordered_deferred' => ':column dipindah ke posisi :position dari :count. Terapkan kolom untuk menyimpan perubahan.',
        'reordered_in_group' => ':column dipindah ke posisi :position dari :count di :group.',
        'reordered_in_group_deferred' => ':column dipindah ke posisi :position dari :count di :group. Terapkan kolom untuk menyimpan perubahan.',
        'actions' => [
            'move_up' => ['label' => 'Pindahkan :column ke atas'],
            'move_down' => ['label' => 'Pindahkan :column ke bawah'],
            'reorder' => ['label' => 'Urutkan ulang kolom'],
        ],
    ],

    'columns' => [
        'editable' => [
            'saving' => 'Menyimpan perubahan...',
            'saved' => 'Perubahan tersimpan.',
            'failure' => 'Penyimpanan belum terkonfirmasi. Muat ulang halaman sebelum mencoba lagi.',
            'unavailable' => 'Data ini tidak bisa diubah lagi.',
        ],
        'icon' => [
            'boolean' => [
                'true' => 'Ya',
                'false' => 'Tidak',
            ],
        ],
    ],

    'actions' => [
        'reorder_record' => ['label' => 'Urutkan ulang data :key'],
        'move_record_up' => ['label' => 'Pindahkan :label ke atas'],
        'move_record_down' => ['label' => 'Pindahkan :label ke bawah'],
        'toggle_record_content' => ['label' => 'Buka/tutup data :key'],
    ],

    'reordering' => [
        'position' => ':label, posisi :position dari :count.',
        'moved' => ':label dipindah ke posisi :position dari :count.',
    ],
];
