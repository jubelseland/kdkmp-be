<x-filament-panels::page>
    {{ $this->table }}

    <div class="mt-6 rounded-xl border border-dashed border-gray-300 bg-gray-50 p-4 dark:border-white/10 dark:bg-gray-900/40">
        <p class="text-sm font-medium text-gray-950 dark:text-white">Catatan</p>
        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-600 dark:text-gray-400">
            <li>Upload bukti tindak lanjut (PDF) dilakukan petugas dinas/pembina lewat form monitoring.</li>
            <li>Upload bukti dari akun koperasi belum tersedia.</li>
        </ul>
        <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">
            Daftar prioritas intervensi memakai klasifikasi 4 warna di menu Ringkasan
            (filter <span class="font-medium">Prioritas</span> / <span class="font-medium">Perlu Pembinaan</span>).
        </p>
    </div>
</x-filament-panels::page>
