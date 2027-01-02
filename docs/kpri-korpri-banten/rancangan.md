# Rancangan pembangunan DIGIKOP KORPRI BANTEN

**Nama aplikasi (brand):** DIGIKOP KORPRI BANTEN. **Koperasi pemilik:** KPRI KORPRI Banten.

**Status:** disetujui, diperbarui 2 Januari 2027. Tahap 0 sampai 2 selesai kecuali backup, tahap 3 berjalan. Kebutuhan dan pertanyaan terbuka ada di [kebutuhan.md](./kebutuhan.md).

## 1. Keputusan dasar

| Hal | Keputusan |
| --- | --- |
| Kode | Satu repo, satu `main`. Tidak ada branch panjang berisi kode khusus DIGIKOP |
| Server | DIGIKOP di server terpisah, database dan rahasia sendiri |
| CI/CD | GitLab khusus SIMERAHPUTIH, GitHub khusus DIGIKOP (lihat bagian 2a) |
| Database | MySQL, sama dengan SIMERAHPUTIH; database DIGIKOP terpisah |
| Koperasi | Satu koperasi tipe `umum`, panel `/koperasi` |
| Anggota | ASN, PPPK, non-ASN; sekitar 1.000 orang, sekitar 44 OPD |
| Pendaftaran | Tidak ada pendaftaran lewat web. Pengurus didaftarkan secara internal, anggota lewat aplikasi mobile |
| Panel | Hanya `/koperasi` (pengurus) dan `/ops` (tim pengelola); panel lain ditutup |

Pisahkan repo bila: source code harus milik KPRI, atau sebagian besar aturan inti (simpanan, pinjaman, akuntansi) harus berbeda.

## 2. Dua jenis pembeda

| Pembeda | Disimpan di | Mengatur |
| --- | --- | --- |
| **Brand** | `.env` (`APP_BRAND=digikop`) | Landing, login, daftar, logo, nama, warna, halaman khusus. Berlaku sebelum pengguna memilih koperasi |
| **Fitur** | Pengaturan koperasi (`employee_features_enabled`, default mati; hanya tim ops) | Data kepegawaian, OPD, plafon per status, potong tunkin |

Aturan:

- Tidak ada `if` berdasarkan nama atau ID koperasi.
- Fitur yang mati berarti menu, URL, API, jadwal, dan izinnya ikut mati.
- Migrasi hanya menambah tabel atau kolom nullable.

## 2a. Branch dan deploy

| Server | Cara deploy |
| --- | --- |
| SIMERAHPUTIH dev | push `dev` ke GitLab |
| SIMERAHPUTIH prod | push `main` ke GitLab |
| DIGIKOP dev | push `dev` ke GitHub (otomatis) |
| DIGIKOP prod | **Ditunda** selama masih tahap pengembangan |

- Branch kerja satu: `dev`. Isinya sama di GitHub dan GitLab. Push ke GitHub dulu (`git push origin dev`), cek di DIGIKOP, baru ke GitLab (`git push gitlab dev`).
- Pekerjaan besar dibuat di branch fitur dari `dev`, lalu digabung kembali setelah diuji. Branch fitur tidak ikut ter-deploy.
- Staging SIMERAHPUTIH di GitHub sudah tidak dipakai.
- Fitur DIGIKOP harus mati secara bawaan, karena `main` yang sama juga naik ke SIMERAHPUTIH.

## 3. Rancangan data

| Tabel atau kolom | Isi |
| --- | --- |
| `cooperatives.employee_features_enabled` | Saklar fitur |
| `agencies` | OPD: koperasi, nama, kode, nama dan kontak bendahara, aktif |
| `member_employments` | Anggota, status (`pns`, `pppk`, `non_asn`, `retired`), NIP, OPD, golongan (opsional), tanggal pensiun atau akhir kontrak (opsional) |
| `loan_type_limits` | Jenis pinjaman, status pegawai, boleh mengajukan, plafon, tenor maksimal, dibatasi saldo simpanan. Kosong berarti mengikuti jenis pinjaman |
| `loan_types` (kolom baru) | Saklar: angsuran harus lunas sebelum tanggal pensiun atau akhir kontrak |
| `payroll_deduction_batches` | Koperasi, OPD, periode, status (`draft`, `sent`, `processed`, `cancelled`); unik per OPD, sumber potongan, dan periode |
| `payroll_deduction_items` | Batch, anggota, sumber tagihan, jumlah ditagih, jumlah diterima, status |

### Status pegawai

| Status | Mencakup | NIP | OPD | Cara bayar |
| --- | --- | --- | --- | --- |
| PNS | PNS dan CPNS | Wajib | Wajib | Potong tunkin |
| PPPK | Penuh waktu dan paruh waktu, plafon sama | Wajib | Wajib | Potong gaji pokok, karena tidak menerima tunkin/TPP |
| Non-ASN | Honorer, kontrak, outsourcing | Opsional | Wajib | Bayar langsung (asumsi, perlu dipastikan) |
| Pensiunan | Anggota yang sudah pensiun; tetap boleh menjadi anggota | Opsional | OPD terakhir, opsional | Bayar langsung |

Cara bayar di atas hanya bawaan; pengurus bisa menggantinya per anggota (dibangun di tahap 6).

### Aturan pinjaman per status

Diatur pengurus di Pengaturan > Jenis Pinjaman, bukan di kode:

- Tiap jenis pinjaman punya aturan per status: boleh mengajukan, plafon, tenor maksimal, dan dibatasi saldo simpanan.
- Berlaku di panel dan aplikasi mobile, dan diperiksa lagi saat pinjaman disetujui. Pinjaman yang sudah berjalan tidak berubah.
- Hanya muncul bila fitur pegawai menyala; koperasi lain tetap memakai satu plafon.
- Simpanan yang menjamin pinjaman tidak boleh ditarik sampai pinjamannya lunas.

Usulan nilai awal, menunggu persetujuan KPRI:

- Pensiunan boleh meminjam paling banyak sebesar saldo simpanannya, tenor paling lama 12 bulan.
- Angsuran terakhir harus jatuh sebelum tanggal pensiun atau akhir kontrak.
- Sisa pinjaman saat pensiun dini dilunasi sekaligus, atau dilanjutkan dengan bayar langsung lewat perjanjian tertulis.

## 4. Alur potong tunkin dan gaji

PNS dipotong dari tunkin dan PPPK dari gaji pokok, jadi daftarnya perlu dipisah menurut sumber potongan. Non-ASN dan pensiunan tidak masuk daftar.

1. Petugas memilih periode. Sistem menyusun satu batch per OPD dari simpanan wajib, angsuran jatuh tempo, tunggakan, dan belanja kredit.
2. Daftar diekspor dengan format yang dipakai sekarang (kop, No. Anggota, Nama, Wajib, Sukarela, USP, Multiguna, Jumlah, angsuran ke-/tenor, tanda tangan).
3. Bendahara OPD memotong dan menyetor.
4. Petugas mengisi atau mengimpor jumlah yang diterima, melihat ringkasan, lalu memproses.
5. Sistem melunasi tagihan menurut urutan prioritas, membuat jurnal **draft**, dan menyisakan kekurangan sebagai tunggakan.

Ketentuan:

- Urutan bawaan (dapat diubah): wajib, USP, multiguna, belanja kredit, sukarela.
- Satu tagihan tidak boleh masuk dua batch yang masih terbuka, dan tidak bisa diproses dua kali.
- Pembayaran sebagian perlu dibuat: `markSchedulesPaid` saat ini hanya melunasi penuh.
- Pembatalan batch yang sudah diproses memakai pembalikan jurnal, bukan hapus data.
- Kelebihan setoran tidak diproses otomatis; dicatat untuk diputuskan petugas.

## 5. Tahapan

Tiap tahap satu branch fitur, diuji, lalu berhenti untuk ditinjau.

| Tahap | Isi | Selesai bila | Branch atau status |
| --- | --- | --- | --- |
| 0. Persiapan | Selesaikan perubahan belum di-commit di `dev-farhan`, tarik `dev-ade` ke dalamnya | Test lulus, tidak ada konflik tersisa | Selesai |
| 1. Brand | Konfigurasi brand; landing, auth, panel, PDF, email; halaman lama kembali jadi bawaan | Tanpa `APP_BRAND` tampilan sama seperti `main` | Selesai |
| 2. Server DIGIKOP | Ganti `deploy-staging.yml` menjadi workflow dev DIGIKOP (pemicu branch `dev`), workflow prod ditunda, hapus `ci-docker.yml` lama, server, backup; matikan portal KDKMP dan Simkopdes | Halaman DIGIKOP tayang di server uji | Tayang, portal ditutup; backup dan `SIMKOPDES_ENABLED=false` di server belum dipastikan |
| 3. Kepegawaian | 3a saklar fitur, 3b OPD, 3c data kepegawaian di form anggota panel, 3d data kepegawaian di API pendaftaran mobile | Anggota KPRI terdaftar lengkap; koperasi lain tidak berubah | `feat/digikop-data-pegawai` |
| 4. Aturan pinjaman | Izin, plafon, dan tenor per status lewat UI, pelunasan sebelum pensiun (form admin, API, persetujuan); hitungan angsuran tidak diubah | Pengajuan melebihi plafon statusnya ditolak; jadwal angsuran sama seperti sekarang | `feat/digikop-aturan-pinjaman` |
| 5. Migrasi data | Impor OPD, anggota (nomor anggota lama dipertahankan), saldo simpanan, pinjaman berjalan | Total saldo dan sisa pinjaman cocok dengan catatan KPRI | `feat/digikop-impor-pinjaman` |
| 6. Susun potongan | Batch per OPD dan ekspor | Hasil ekspor cocok dengan daftar manual satu bulan | `feat/digikop-potong-susun` |
| 7. Proses potongan | Input hasil, alokasi sebagian, pelunasan, jurnal, pembatalan | Kasus penuh, sebagian, gagal, dan batal lulus test | `feat/digikop-potong-proses` |
| 8. Uji jalan | Satu periode berjalan berdampingan dengan cara manual | Selisih nol, disetujui pengurus | - |

Setiap tahap yang menyentuh kode bersama diuji dua kondisi: fitur mati dan menyala.

## 6. Yang harus dipastikan sebelum tahap terkait

| Pertanyaan | Asumsi sementara | Menghambat tahap |
| --- | --- | --- |
| Persentase bunga dan tenor | Flat 0,9% / 1% per bulan | 4 |
| Plafon non-ASN | Memakai plafon jenis pinjaman | 4 |
| Plafon dan tenor pensiunan, pelunasan sebelum pensiun | Usulan di bagian 3 | 4 |
| Apakah non-ASN dipotong lewat OPD | Umumnya tidak, bayar langsung; bisa diganti per anggota | 6 |
| Apakah potongan PPPK dari gaji pokok memakai bendahara dan format daftar yang sama | Kolom sama, daftar terpisah, petugas bisa berbeda; OPD boleh punya dua kontak | 6 |
| Data lama berupa apa dan mulai periode mana | Excel | 5 |
| Siapa yang memotong dan menyetor | Bendahara OPD | 6 |
| Urutan prioritas bila kurang | Lihat bagian 4 | 7 |
| Alur persetujuan pinjaman | Seperti yang ada sekarang | Di luar tahap; tambah tahap bila berbeda |
| Top-up, jaminan, mutasi, meninggal | Belum dirancang | Di luar tahap |

## 7. Di luar lingkup

Sistem penggajian penuh, syariah, Simkopdes, portal pimpinan, dan tata letak panel yang berbeda total.
