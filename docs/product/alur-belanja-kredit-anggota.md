# Alur Belanja Kredit Anggota (ringkas)

Detail lengkap, daftar berkas, dan titik penyesuaian: [belanja-kredit-anggota.md](belanja-kredit-anggota.md).

## Tujuan
Anggota bisa belanja di kasir dulu dan bayar belakangan, dalam batas limit yang ditentukan pengurus. Koperasi mencatat tagihannya, menerima pelunasan, dan melihat siapa yang menunggak.

## Alur

```
Atur limit ──► Belanja kredit di kasir ──► Tagihan (piutang) ──► Pelunasan ──► Lunas
                                                                  │
                          Fase 1: tunai / transfer                │
                          Fase 2: potong Simpanan Sukarela        │
                          Fase 3: potong gaji (impor hasil)       ▼
                                                        Kartu piutang & umur piutang
```

1. **Atur limit** anggota (alasan wajib). Anggota nonaktif atau pembeli umum tidak bisa kredit.
2. **Belanja di kasir**: pilih anggota, metode **Kredit anggota**. Limit dicek di server; lewat limit butuh persetujuan pengurus toko. Tidak ada uang masuk laci. Struk mencetak KREDIT dan jatuh tempo (tanggal 25 bulan berikutnya).
3. **Pelunasan**, tagihan tertua dilunasi dulu:
   - **Tunai**: masuk laci shift kasir.
   - **Transfer**: menunggu konfirmasi bendahara.
   - **Potong simpanan sukarela** (fase 2): perlu persetujuan tertulis anggota dan menyisakan saldo minimal.
   - **Potong gaji** (fase 3): buat daftar tagihan jatuh tempo, kirim ke pemberi kerja, lalu impor hasil potongannya. Satu daftar hanya bisa diimpor sekali.
4. **Retur** belanja kredit membatalkan tagihan dan mengembalikan stok dan limit. Kelebihan bayar kembali ke asalnya (tunai atau Simpanan Sukarela).
5. **Anggota yang masih berutang tidak bisa mengundurkan diri**; piutang macet hanya bisa dihapus buku oleh bendahara dengan keputusan pengurus.

Semua perubahan tagihan tercatat siapa, kapan, dan alasannya. Tagihan dan pelunasan tidak dihapus, hanya dibatalkan.

## Arah link (ganti `{koperasi}` dengan slug koperasi)

| Layar | Link | Menu |
|---|---|---|
| Kasir (belanja kredit, tombol Pelunasan kredit) | `/admin/{koperasi}/pos` | Kasir |
| Daftar tagihan, terima pelunasan | `/admin/{koperasi}/piutang-anggota` | Toko & Penjualan → Piutang Anggota |
| Limit anggota, persetujuan potong simpanan, saldo minimal | `/admin/{koperasi}/piutang-anggota/limit` | tombol **Limit anggota** |
| Laporan umur piutang | `/admin/{koperasi}/piutang-anggota/umur-piutang` | tombol **Umur piutang** |
| Kartu piutang per anggota | `/admin/{koperasi}/piutang-anggota/kartu/{id anggota}` | aksi **Kartu piutang** |
| Potong gaji (buat daftar, unduh, impor) | `/admin/{koperasi}/piutang-anggota/potong-gaji` | tombol **Potong gaji** |
| Riwayat pelunasan, konfirmasi transfer, pembatalan | `/admin/{koperasi}/pelunasan-kredit` | Toko & Penjualan → Pelunasan Kredit |

Contoh: `http://127.0.0.1:8000/admin/kdmp-kosambi-sukadiri/piutang-anggota`.

## Sebelum dipakai di server
```
php artisan migrate --force
php artisan db:seed --class=MemberCreditPermissionSeeder --force
php artisan optimize:clear
```
Seeder itu juga membuat metode pembayaran **Kredit anggota** untuk setiap koperasi. Metode ini baru muncul di kasir bila anggota sudah dipilih, aktif, **limitnya lebih dari Rp0**, dan tidak sedang menunggak.
