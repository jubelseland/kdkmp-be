# Alur Belanja Kredit Anggota (ringkas)

Detail lengkap, daftar berkas, dan titik penyesuaian: [belanja-kredit-anggota.md](belanja-kredit-anggota.md).

## Tujuan
Anggota bisa belanja di kasir dulu dan bayar belakangan, dalam batas limit yang ditentukan pengurus. Koperasi mencatat tagihannya, menerima pelunasan, dan melihat siapa yang menunggak.

## Alur

```
Atur limit ──► Belanja kredit di kasir ──► Tagihan (piutang) ──► Pelunasan ──► Lunas
                                                                  │
                          Tunai / transfer                        │
                          Potong Simpanan Sukarela                ▼
                                                        Kartu piutang & umur piutang
```

1. **Atur limit** anggota (alasan wajib). Anggota nonaktif atau pembeli umum tidak bisa kredit.
2. **Belanja di kasir**: pilih anggota, metode **Kredit anggota**. Limit dicek di server; lewat limit butuh persetujuan pengurus toko. Tidak ada uang masuk laci. Struk mencetak KREDIT dan jatuh tempo (tanggal 20 bulan berikutnya).
3. **Pelunasan**, tagihan tertua dilunasi dulu:
   - **Tunai**: masuk laci shift kasir.
   - **Transfer**: menunggu konfirmasi bendahara.
   - **Potong simpanan sukarela**: langsung dari saldo Simpanan Sukarela anggota. Tanpa persetujuan tertulis dan tanpa saldo minimal; saldo boleh dipakai sampai habis, kecuali yang ditahan untuk penarikan yang belum dicairkan. Ditolak hanya bila anggota tidak punya rekening Simpanan Sukarela, saldo tidak cukup, jumlah tidak valid, atau melebihi sisa piutang.
4. **Retur** belanja kredit membatalkan tagihan dan mengembalikan stok dan limit. Kelebihan bayar kembali ke asalnya (tunai atau Simpanan Sukarela).
5. **Anggota yang masih berutang tidak bisa mengundurkan diri atau dihapus**; piutang macet hanya bisa dihapus buku oleh bendahara dengan keputusan pengurus. Setelah dihapus buku, belanjanya tidak bisa diretur atau dihapus dan pelunasannya tidak bisa dibatalkan.

Semua perubahan tagihan tercatat siapa, kapan, dan alasannya. Tagihan dan pelunasan tidak dihapus, hanya dibatalkan.

## Arah link (ganti `{koperasi}` dengan slug koperasi)

Semua layar piutang ada dalam satu menu **Toko & Penjualan → Piutang Anggota**. Berpindah antar layar lewat tab di atas halaman (Tagihan, Pelunasan, Limit Anggota, Umur Piutang); halaman yang sedang dibuka ditandai.

| Layar | Link | Tab |
|---|---|---|
| Kasir (belanja kredit, tombol Pelunasan kredit) | `/admin/{koperasi}/pos` | Kasir |
| Daftar tagihan, terima pelunasan | `/admin/{koperasi}/piutang-anggota/tagihan` | Tagihan |
| Detail tagihan | `/admin/{koperasi}/piutang-anggota/tagihan/{id}` | menu ⋮ → Lihat |
| Riwayat pelunasan, konfirmasi transfer, pembatalan | `/admin/{koperasi}/piutang-anggota/pelunasan` | Pelunasan |
| Limit anggota | `/admin/{koperasi}/piutang-anggota/limit-anggota` | Limit Anggota |
| Laporan umur piutang | `/admin/{koperasi}/piutang-anggota/umur-piutang` | Umur Piutang |
| Kartu piutang per anggota | `/admin/{koperasi}/piutang-anggota/tagihan/kartu/{id anggota}` | menu ⋮ → Kartu piutang |

Nomor transaksi di tabel Tagihan adalah tautan ke detail transaksi kasir (`/admin/{koperasi}/pos-transactions/{id}`), hanya untuk pengguna yang berhak melihat transaksi kasir. Tombol **Terima pelunasan** ada di kanan atas halaman Tagihan dan Pelunasan, hanya untuk pengguna dengan izin `ReceivePayment:MemberCredit`. Semua aksi per baris tabel berada dalam satu menu titik tiga di ujung kanan.

Contoh: `http://127.0.0.1:8000/admin/kdmp-kosambi-sukadiri/piutang-anggota/tagihan`.

## Sebelum dipakai di server
```
php artisan migrate --force
php artisan db:seed --class=MemberCreditPermissionSeeder --force
php artisan optimize:clear
```
Seeder itu juga membuat metode pembayaran **Kredit anggota** untuk setiap koperasi. Metode ini baru muncul di kasir bila anggota sudah dipilih, aktif, **limitnya lebih dari Rp0**, dan tidak sedang menunggak.
