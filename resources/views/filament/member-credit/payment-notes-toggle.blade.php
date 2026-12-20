{{--
    Tautan kecil "Tambah catatan" untuk modal Terima pelunasan. Berada di dalam Group ber-x-data { open, hasNote };
    kolom Catatan ada di Group yang sama dan hanya disembunyikan (tidak dihapus) saat ditutup, jadi isinya tetap ikut tersimpan.
--}}
<div class="flex items-center gap-3" style="font-size:.8125rem">
    <button type="button" x-show="! open" x-on:click="open = true; $nextTick(() => $root.querySelector('textarea')?.focus())"
        class="font-medium text-primary-600 hover:underline dark:text-primary-400">
        <span x-text="hasNote ? '✎ Lihat catatan' : '＋ Tambah catatan (opsional)'"></span>
    </button>
    <template x-if="open">
        <div class="flex items-center gap-3">
            <button type="button" x-on:click="hasNote = ($root.querySelector('textarea')?.value ?? '').trim() !== ''; open = false"
                class="font-medium text-primary-600 hover:underline dark:text-primary-400">Tutup</button>
            <button type="button"
                x-on:click="const t = $root.querySelector('textarea'); if (t) { t.value = ''; t.dispatchEvent(new Event('input', { bubbles: true })); t.dispatchEvent(new Event('change', { bubbles: true })); } hasNote = false; open = false"
                class="font-medium text-gray-500 hover:underline dark:text-gray-400">Hapus catatan</button>
        </div>
    </template>
</div>
