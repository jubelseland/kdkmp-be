# Checklist UAT — Portal Pimpinan KDKMP

Urutan uji supaya alur data masuk akal: **siapkan fondasi → input dinas → lihat pimpinan → laporan**.

**Base URL:** `http://127.0.0.1:8000`  
**Akun demo** (password: `password`):

| Peran | Email | Panel |
| --- | --- | --- |
| Pimpinan | `pimpinan@kdkmp.co.id` | `/pimpinan` |
| Pembina / monev | `pembina@kdkmp.co.id` | `/superadmin` (dinas) |

Legenda: ☐ belum · ☑ OK · ✗ gagal (catat di kolom Catatan)

---

## 0. Persiapan (sekali di awal)

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| 0.1 | Migrasi & seeder sudah jalan (`migrate`, role pimpinan/pembina, user demo) | Login kedua akun berhasil | ☐ |
| 0.2 | Ada minimal 1–2 KDKMP + desa/kecamatan | Muncul di Data Koperasi | ☐ |
| 0.3 | Superadmin/ops: buat **Periode triwulan** (mis. 2026 Q1) status terbuka | Muncul di filter periode | ☐ |
| 0.4 | (Opsional) Sync SIMKOPDES pengurus, atau pakai data uji matching | Tab Pengurus tidak kosong | ☐ |

---

## Alur A — Input dinas (Pembina)

Login: `pembina@…` → `/superadmin` → buka **satu KDKMP** (View).

### A1. Dokumen / arsip

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| A1.1 | Tab **Dokumen** → unggah PDF jenis dokumen | File tersimpan, badge kelengkapan naik | ☐ |

### A2. Monitoring BA LHP

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| A2.1 | Tab **Monitoring** → Tambah / edit untuk periode uji | Form BA LHP (SP, hadir, tim, LHP, angka) | ☐ |
| A2.2 | Isi **tanggal LHP** | **Batas TL** = LHP + 90 hari terisi otomatis | ☐ |
| A2.3 | Tambah ≥1 temuan + rekomendasi (aspek KKPKK), status **Open** | Temuan tersimpan | ☐ |
| A2.4 | (Opsional) Satu temuan status **Selesai** + unggah **bukti PDF** | Tanpa PDF → error; dengan PDF → sukses | ☐ |
| A2.5 | Status monitoring = **Sudah** | Koperasi masuk “sudah dimonitor” | ☐ |

### A3. 6 indikator kinerja

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| A3.1 | Tab **Kinerja** → isi skor periode uji | Tersimpan; nanti muncul di menu KKPKK pimpinan | ☐ |

### A4. Matching pengurus (tab Pengurus)

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| A4.1 | Tab **Pengurus** | Kolom **SIMERAHPUTIH**: Belum anggota / Anggota tanpa akun / Punya akun | ☐ |
| A4.2 | Samakan NIK official dengan anggota (± akun) | Badge berubah sesuai | ☐ |

### A5. Snapshot periode (ops / superadmin yang berwenang)

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| A5.1 | Ambil snapshot periode (`pimpinan:capture-period-snapshots {id}` atau aksi di master periode) | Snapshot ada | ☐ |
| A5.2 | (Opsional UAT lanjutan) Kunci periode `--lock` | Dashboard mode **snapshot** | ☐ |

---

## Alur B — Baca pimpinan (urutan menu)

Login: `pimpinan@…` → `/pimpinan`.  
**Jangan bisa create/edit** monitoring/dokumen (read-only).

### B1. Ringkasan `/pimpinan` (atau `/pimpinan` dashboard)

```
Filter periode + kecamatan
    → kartu KPI (klik = drill-down daftar KDKMP)
    → pemakaian sistem 4 level
    → pemetaan 4 warna + alert
    → sebaran kecamatan / ekspor Excel kecamatan
```

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| B1.1 | Buka Ringkasan, pilih periode uji | Angka profil + monitoring muncul | ☐ |
| B1.2 | Klik kartu (mis. Aktif / Belum akun / Prioritas) | Masuk daftar KDKMP terfilter | ☐ |
| B1.3 | Lihat kartu **4 warna** + alert prioritas / TL open | Sesuai data A2–A3 | ☐ |
| B1.4 | **Ekspor Excel kecamatan** | File Excel terunduh | ☐ |

### B2. Monitoring `/pimpinan/monitoring`

```
Periode → coverage sudah/belum % → (jika 2 snapshot) tren anggota/omset/aset/modal
```

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| B2.1 | Pilih periode yang sudah diisi A2 | Ada “sudah dimonitor” ≥ 1 | ☐ |
| B2.2 | Jika ada 2 periode ber-snapshot | Blok tren naik/turun muncul | ☐ |

### B3. Pembinaan `/pimpinan/pembinaan`

```
Kartu status TL → filter tabel rekomendasi → link Profil KDKMP → kolom Bukti
```

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| B3.1 | Lihat rekomendasi dari A2 | Temuan/rekomendasi tampil | ☐ |
| B3.2 | Klik kartu Belum selesai / Selesai / Terlambat | Tabel terfilter | ☐ |
| B3.3 | Kolom **Bukti** | Ada / Belum; yang A2.4 = Ada | ☐ |
| B3.4 | Aksi **Profil** | Buka profil KDKMP read-only | ☐ |

### B4. KKPKK `/pimpinan/kkpkk`

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| B4.1 | Pilih periode | Agregat MVP 6 (bukan predikat 55) | ☐ |
| B4.2 | Bandingkan dengan input A3 | Jumlah dinilai / kategori masuk akal | ☐ |

### B5. Laporan `/pimpinan/laporan` ← poin 10 requirement

```
Pilih “Periode X · Kecamatan Y” → lihat ringkasan on-screen → Unduh Excel
```

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| B5.1 | Set filter sama seperti skenario stakeholder | Header filter aktif benar | ☐ |
| B5.2 | Scroll: 4 warna, TL, MVP, tren, sebaran kecamatan, antrian prioritas | Bagian terisi dari data A | ☐ |
| B5.3 | **Unduh Excel laporan** | Satu file Excel multi-sheet | ☐ |

### B6. Data Koperasi + profil 1 KDKMP

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| B6.1 | Menu Data Koperasi / daftar setelah drill-down | Filter status/kecamatan/usage/condition jalan | ☐ |
| B6.2 | Buka 1 KDKMP | Tab dokumen, monitoring, pengurus **view**; tidak bisa ubah sebagai pimpinan | ☐ |

---

## Alur C — Smoke negatif (cepat)

| # | Langkah | Harapan | ☐ |
| --- | --- | --- | --- |
| C1 | Pimpinan coba akses create monitoring | Ditolak / tidak ada tombol | ☐ |
| C2 | Login pembina ke `/pimpinan` (jika affiliation dinas) | Tidak masuk panel pimpinan | ☐ |
| C3 | Temuan Done tanpa bukti PDF | Validasi gagal | ☐ |

---

## Urutan disarankan dalam 1 sesi (~45–60 menit)

1. **0** Persiapan  
2. **A1 → A2 → A3** (isi 1 koperasi lengkap)  
3. **A4** (cek badge pengurus)  
4. **B1 → B2 → B3 → B4 → B5 → B6** (ikuti menu kiri)  
5. **C** smoke negatif  
6. (Opsional) **A5** snapshot + ulangi B1/B2 mode terkunci  

---

## Catatan hasil UAT

| Tanggal | Tester | Ringkas temuan | Blokir? |
| --- | --- | --- | --- |
| | | | |

**Yang sengaja belum diuji sebagai “selesai penuh”:** KKPKK 55 komponen, upload bukti dari portal koperasi, laporan keuangan PDF formal dinas, role camat (tidak ada).
