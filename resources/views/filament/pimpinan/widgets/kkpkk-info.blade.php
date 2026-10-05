<x-filament-widgets::widget>
    <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 dark:border-amber-500/30 dark:bg-amber-500/10">
        <p class="text-sm font-medium text-amber-900 dark:text-amber-200">
            Saat ini memakai 6 indikator kinerja
        </p>
        <p class="mt-1 text-sm text-amber-800 dark:text-amber-300/90">
            Angka di halaman ini dihitung dari 6 indikator yang sudah disepakati. Penilaian resmi KKPKK yang lebih lengkap belum dipakai.
        </p>
    </div>

    <x-filament::section>
        <x-slot name="heading">
            Enam indikator kinerja
        </x-slot>

        <ol class="list-decimal space-y-1 pl-5 text-sm text-gray-700 dark:text-gray-300">
            @foreach ($reference['mvp_indicators'] as $indicator)
                <li>{{ $indicator['label'] }}</li>
            @endforeach
        </ol>
        <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
            Pengisian angka dilakukan petugas di profil koperasi, tab <strong>Kinerja</strong>.
        </p>
    </x-filament::section>

    <div class="mt-4 rounded-xl border border-dashed border-gray-300 bg-gray-50 p-4 dark:border-white/10 dark:bg-gray-900/40">
        <p class="text-sm font-medium text-gray-950 dark:text-white">Referensi KKPKK penuh (belum aktif)</p>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            Penilaian resmi KKPKK (4 aspek, 55 komponen) masih menjadi rencana berikutnya dan belum dipakai untuk angka di atas.
        </p>
    </div>
</x-filament-widgets::widget>
