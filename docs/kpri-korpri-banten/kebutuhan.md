# Kebutuhan awal DIGIKOP KORPRI BANTEN

**Nama aplikasi (brand):** DIGIKOP KORPRI BANTEN. **Koperasi pemilik:** KPRI KORPRI Banten.

**Status:** draf, 23 Desember 2026. Disusun dari isi kode saat ini dan pola umum koperasi pegawai. Sebagian sudah dijawab (bagian 4); **selebihnya belum dikonfirmasi ke pengurus KPRI.**

Keputusan teknis: server terpisah. Usulan: satu repo dan satu branch, KPRI memakai koperasi tipe `umum` (panel `/koperasi`).

## 1. Yang sudah ada dan bisa dipakai

| Area | Catatan |
| --- | --- |
| Anggota | Data anggota, akun login, pengunduran diri, impor anggota |
| Simpanan | Jenis simpanan, tagihan bulanan otomatis, penarikan, jasa simpanan, impor saldo awal dan transaksi |
| Pinjaman | Jenis pinjaman (biaya admin, provisi, denda, kelipatan simpanan), angsuran, kolektibilitas, PPAP |
| SHU | Alokasi, distribusi ke Simpanan Sukarela, impor kontribusi migrasi |
| Akuntansi | COA, jurnal, neraca, hasil usaha, arus kas, perubahan ekuitas, aset tetap |
| Toko | Kasir, inventori, belanja kredit anggota |
| RAT | Rapat dan notulen |

## 2. Celah yang sudah terlihat di kode

| Kebutuhan | Kondisi sekarang | Perkiraan lingkup |
| --- | --- | --- |
| **Potong gaji** (simpanan, angsuran, belanja kredit) | Tidak ada. Versi untuk belanja kredit dihapus pada commit `4ff0dfb9`; bisa jadi bahan awal, tetapi tidak mencakup simpanan dan pinjaman | Besar |
| **Data kepegawaian** (NIP, OPD/instansi, golongan, bendahara gaji) | Anggota hanya punya pekerjaan (`occupation`) | Sedang |
| **Bunga pinjaman selain flat** | Jadwal angsuran hanya flat (`LoanScheduleCalculator`) | Sedang, bila diperlukan |
| **Plafon pinjaman per status pegawai** (mis. ASN Rp75 juta, PPPK Rp25 juta) | Plafon hanya satu per jenis pinjaman (`min_amount`, `max_amount`) | Sedang |
| **Impor pinjaman berjalan** | Tidak ada importer pinjaman di `app/Imports` | Sedang, hampir pasti perlu untuk migrasi |

## 3. Alur potong gaji yang diusulkan

1. Awal bulan, sistem menyusun daftar potongan per OPD: simpanan wajib, angsuran pinjaman, belanja kredit.
2. Daftar diekspor (Excel) untuk bendahara gaji tiap OPD.
3. Bendahara memotong gaji dan menyetor ke koperasi.
4. Hasil potongan diimpor kembali: penuh, sebagian, atau gagal.
5. Sistem melunasi tagihan, membuat jurnal draft, dan menyisakan yang kurang sebagai tunggakan.

## 3a. Format daftar potongan yang dipakai sekarang

Sumber: contoh daftar satu OPD, November 2026.

- Judul "Daftar Potongan **Tunkin**", satu daftar per OPD per bulan, ditandatangani petugas koperasi.
- Kolom: No, No. Anggota, Nama, Simpanan (Wajib, Sukarela), Angsuran Piutang (USP, Multiguna), Jumlah, Ket.
- Ket berisi angsuran ke-/tenor (mis. `5/24`); dua pinjaman ditulis `13/30-10/30`.
- Simpanan wajib pada contoh Rp100.000 per anggota.
- Nilai angsuran pada contoh cocok dengan bunga flat 0,9% atau 1% per bulan, dibulatkan ke atas ke Rp100. **Ini dugaan dari angka, perlu dikonfirmasi.** Belum ada ketentuan pembulatan, jadi sistem mengikuti hitungan yang sekarang.

Perlu ditanyakan: arti baris yang disorot kuning (dugaan: pinjaman baru, angsuran ke-1), dan cara menulis Ket bila ada dua pinjaman (satu baris contoh hanya berisi satu angka).

## 4. Pertanyaan untuk pengurus KPRI

Tanda **Usulan** berarti praktik yang lazim menurut perkiraan penyusun, belum dikonfirmasi.

### Potong gaji
1. Siapa yang memotong: bendahara tiap OPD, bank penyalur gaji, atau BPKAD?
   - Belum diketahui. **Usulan:** bendahara OPD, atau bank penyalur lewat autodebet.
2. Ada berapa OPD, dan apa format daftar potongan?
   - **Jawab:** sekitar 44 OPD; format di bagian 3a.
3. Kalau tidak cukup, komponen mana yang didahulukan?
   - Belum diketahui. **Usulan:** simpanan wajib, angsuran USP, angsuran multiguna, belanja kredit, simpanan sukarela. Urutannya bisa diatur.
4. Apakah TPP/tukin juga dipotong?
   - **Dari contoh daftar:** ya, potongan diambil dari tunkin. PPPK dipotong dari gaji pokok, karena tidak menerima tunkin/TPP.

### Keanggotaan
5. Berapa jumlah anggota? Apakah PPPK dan non-ASN boleh menjadi anggota?
   - **Jawab:** sekitar 1.000; PPPK dan non-ASN boleh.
6. Bagaimana perlakuan saat anggota pensiun, mutasi, atau meninggal?
   - **Jawab:** pensiunan boleh tetap menjadi anggota. Cara bayar dan aturan pinjamannya diusulkan di rancangan bagian 3; mutasi dan meninggal belum dibahas.

### Simpanan dan pinjaman
7. Jenis simpanan, nominal, dan perbedaan per golongan?
   - **Jawab:** pokok, wajib, sukarela; nominal diatur per jenis. Plafon pinjaman diatur per status pegawai (contoh ASN Rp75 juta, PPPK Rp25 juta). Plafon non-ASN belum diketahui.
   - **Jawab:** sejauh ini plafon hanya dibedakan oleh status pegawai, bukan golongan. PPPK paruh waktu sama dengan PPPK.
8. Metode bunga, tenor, dan plafon tiap jenis pinjaman?
   - **Jawab:** saat ini flat. Persentase dan tenor belum dikonfirmasi.
9. Siapa yang menyetujui pinjaman, dan apakah perlu rekomendasi bendahara OPD?
   - Belum diketahui. **Usulan:** rekomendasi bendahara OPD (sisa tunkin cukup), verifikasi petugas, lalu persetujuan pengurus; disertai surat kuasa potong.
10. Apakah boleh top-up sebelum lunas? Ada jaminan atau asuransi kredit?
    - Belum diketahui.

### SHU dan akuntansi
11. Komponen dan persentase pembagian SHU menurut AD/ART?
12. Standar laporan yang dipakai (misalnya SAK EP atau SAK ETAP)?

### Operasional dan migrasi
13. Unit usaha apa saja: simpan pinjam, toko, lainnya?
14. Data sekarang disimpan di mana (aplikasi lama atau Excel), dan mulai periode mana dipindahkan?
15. Perlu aplikasi mobile untuk anggota?
    - **Jawab:** ya, anggota mendaftar lewat aplikasi mobile. Pengurus didaftarkan secara internal.
16. Pembayaran lewat bank mana? Apakah perlu virtual account?

## 5. Di luar lingkup (usulan)

- Sistem penggajian penuh.
- Sinkronisasi Simkopdes dan portal pimpinan KDKMP.
- Syariah.

## 6. Dokumen yang perlu diminta

AD/ART, hasil RAT dan laporan keuangan terakhir, contoh daftar potongan gaji, formulir pinjaman, COA, dan contoh data anggota serta saldo.
