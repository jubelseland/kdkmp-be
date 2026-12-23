{{--
    Tabel pratinjau impor: semua baris dikirim, halaman dan pencarian diatur di browser.
    Tiap <tr> di slot wajib punya atribut data-search berisi teks huruf kecil yang bisa dicari.
    wire:key mengikuti isi tabel agar tabel dibuat ulang, bukan ditambal Livewire, saat berkas berganti.
--}}
@props(['headers', 'placeholder' => 'Cari nama atau nomor anggota', 'perPage' => 25])

@php
    $cell = 'padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.25);text-align:left;';
    $button = 'border:1px solid rgba(128,128,128,.4);border-radius:6px;padding:4px 10px;';
@endphp

<div
    wire:ignore
    wire:key="import-preview-{{ md5($slot->toHtml()) }}"
    x-data="{
        q: '', page: 1, pages: 1, total: 0, perPage: {{ (int) $perPage }},
        apply() {
            const rows = Array.from(this.$refs.body.rows);
            const term = this.q.trim().toLowerCase();
            const found = rows.filter((row) => row.dataset.search.includes(term));
            this.total = found.length;
            this.pages = Math.max(1, Math.ceil(found.length / this.perPage));
            this.page = Math.min(this.page, this.pages);
            rows.forEach((row) => row.style.display = 'none');
            found.slice((this.page - 1) * this.perPage, this.page * this.perPage).forEach((row) => row.style.display = '');
        },
    }"
    x-init="apply()"
    style="margin-bottom:8px;"
>
    <input
        type="search"
        x-model="q"
        x-on:input="page = 1; apply()"
        x-on:keydown.enter.prevent
        placeholder="{{ $placeholder }}"
        aria-label="{{ $placeholder }}"
        style="width:100%;max-width:20rem;margin-bottom:8px;padding:6px 10px;border:1px solid rgba(128,128,128,.4);border-radius:6px;background:transparent;"
    >

    <div style="overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;">
            <thead>
                <tr>
                    @foreach ($headers as $header)
                        <th style="{{ $cell }}">{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody x-ref="body">
                {{ $slot }}
            </tbody>
        </table>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;margin-top:8px;">
        <span x-text="total ? `${(page - 1) * perPage + 1}–${Math.min(page * perPage, total)} dari ${total} baris` : 'Tidak ada baris yang cocok'"></span>
        <span style="display:flex;gap:8px;align-items:center;" x-show="pages > 1">
            <button type="button" style="{{ $button }}" x-on:click="page--; apply()" x-bind:disabled="page <= 1" x-bind:style="page <= 1 && { opacity: .4 }">Sebelumnya</button>
            <span x-text="`Halaman ${page} / ${pages}`"></span>
            <button type="button" style="{{ $button }}" x-on:click="page++; apply()" x-bind:disabled="page >= pages" x-bind:style="page >= pages && { opacity: .4 }">Berikutnya</button>
        </span>
    </div>
</div>
