# Portal Pimpinan KDKMP

Dokumen perencanaan fitur portal eksekutif SIMERAHPUTIH. Sumber: permintaan stakeholder (profil, monitoring, KKPKK, pembinaan, pemetaan, prioritas intervensi, tindak lanjut, arsip, dashboard, pelaporan), plus dua dokumen resmi Dinas: `BA LHP DAN MONEV CSR ONSITE KDKMP.pdf` (format monev on-site) dan `KKPKK Non KSP I dan II REV.xlsx` (rumus & bobot penilaian kesehatan koperasi).

Status: **sebagian diimplementasi** — Fase 1–5: panel, profil, dashboard + drill-down, Monitoring/Pembinaan/KKPKK, role pembina, snapshot + BA LHP, **6 indikator kinerja dikunci**, klasifikasi 4 warna (live + snapshot) + ekspor Excel + bukti TL dinas. Predikat 55 komponen **parkir**. Legenda: ✅ selesai · 🟡 sebagian · ⬜ belum.

Roadmap terpusat semua stream: **[roadmap.md](./roadmap.md)**.

---

## Tujuan

Pimpinan dinas melihat kondisi 274 KDKMP secara agregat, tanpa membaca hasil evaluasi satu per satu, dan langsung tahu mana yang aman, perlu perhatian, atau harus diintervensi.

Sistem operasional (anggota, jurnal, POS, pinjaman, akun) tetap di panel existing. Portal ini adalah **lapisan baca + intelijen**, dengan input dinas di superadmin.

---

## Prinsip

1. **Pisahkan input dinas dan lihat pimpinan.** Superadmin/pembina mengisi monitoring, skor, temuan, rekomendasi. Pimpinan read-only + drill-down.
2. **Semua angka punya periode.** Bandingkan Triwulan I → II → III lewat snapshot, bukan query live yang berubah setiap hari.
3. **Bedakan tiga arti “aktif”.**
   - Aktif operasional: `status = active`
   - Aktif memakai SIMERAHPUTIH: ada transaksi/jurnal di periode
   - Perlu pembinaan / prioritas: hasil klasifikasi 4 warna
4. **Klasifikasi 4 warna adalah rumus, bukan opini.** Satu koperasi bisa hijau di satu dimensi dan merah di dimensi lain. Tampilkan skor gabungan **dan** skor per dimensi.
5. **Jangan tampilkan 0 untuk data yang belum ada.** Setiap metrik keuangan punya flag sumber: `system` / `manual` / `unavailable`.
6. **Setiap kartu angka wajib drill-down** ke daftar KDKMP yang membentuk angka itu.

---

## Yang sudah ada vs yang harus dibangun

**Sudah ada (agregasi / operasional):** master KDKMP, desa/kecamatan, status, anggota, pengurus/pengawas, akun user, omset POS/marketplace, simpanan, pinjaman, jurnal/neraca, AD/ART, peta, dashboard superadmin operasional.

**Sudah dibangun untuk portal pimpinan:** panel `/pimpinan`, dashboard agregat, `KdkmpOverviewService`, `SystemUsageService`, profil KDKMP read-only, model `reporting_periods`, `cooperative_documents`, `cooperative_monitorings` + relation manager di superadmin.

**Belum ada:** predikat KKPKK 55 komponen penuh. **Sudah ada:** klasifikasi 4 warna + prioritas + laporan Excel kecamatan; 6 indikator kinerja; form BA LHP + status TL.

Master 274 adalah **daftar resmi**, bukan `count(cooperatives)`. Dashboard menampilkan target 274 vs terdaftar vs beroperasi vs onboard sistem.

---

## Arsitektur ringkas

```

Data operasional (sudah ada)

        ↓

Snapshot triwulan + pemakaian sistem + arsip

        ↓

Input dinas: monitoring, KKPKK, temuan, rekomendasi, tindak lanjut

        ↓

Mesin klasifikasi 4 warna + antrian prioritas + alert

        ↓

Panel Pimpinan (read-only) → drill-down → ekspor laporan

```

Panel `/pimpinan` sudah hidup. Menu input tetap di superadmin (nanti role `pembina`).

---

## Kelompok pekerjaan

Dikerjakan berurutan di dalam kelompok (mudah → sulit). Kelompok 1–2 dulu, baru 3–4. Dashboard pimpinan boleh skeleton lebih awal, isi menyusul.

### 1. Portal pimpinan

| No | Item | Tingkat | Status | Keterangan |
| --- | --- | --- | --- | --- |
| 1.1 | Panel & akun pimpinan | Mudah | ✅ Selesai | Panel Filament, role `pimpinan` read-only. **Pengguna = pimpinan dinas koperasi, lihat seluruh KDKMP kabupaten** — bukan camat / scope per kecamatan |
| 1.2 | Profil & kondisi 274 KDKMP | Mudah | ✅ Selesai | `KdkmpOverviewService` + kolom kecamatan/anggota/pengurus/pengawas di tabel Data Koperasi. Filter kecamatan = **slice UI**, bukan batasan akses |
| 1.3 | Dashboard kondisi + alert | Sedang | 🟡 Sebagian | Kartu + filter kecamatan/triwulan + **drill-down ke daftar KDKMP**. Alert: belum akun + belum lapor. Periode locked baca snapshot |
| 1.4 | Laporan ringkas | Sulit | 🟡 Sebagian | Menu `/pimpinan/laporan` + unduh Excel (profil, monitoring, 4 warna, TL, kinerja, tren, prioritas, sebaran kecamatan). Bukan laporan keuangan formal penuh |

### 2. Data, arsip, dan monitoring

| No | Item | Tingkat | Status | Keterangan |
| --- | --- | --- | --- | --- |
| 2.1 | Pengukuran pemakaian SIMERAHPUTIH | Mudah | ✅ Selesai | `SystemUsageService` — NIK pengurus/pengawas → `members`, level dari jurnal live (30 hari). Level ikut tersimpan di snapshot per triwulan |
| 2.2 | Arsip dokumen koperasi | Sedang | 🟡 Sebagian | Model + RM + seeder jenis. Role `pembina` sudah bisa upload. Daftar dokumen wajib resmi dinas belum dikunci |
| 2.3 | Indikator arsip digital | Sedang | 🟡 Sebagian | Kartu dashboard + `KdkmpOverviewService::documentCompleteness()` jalan. Daftar dokumen wajib resmi dinas belum dikunci |
| 2.4 | Input hasil monitoring | Sedang | 🟡 Sebagian | Form BA LHP diperluas: berita acara (SP, hadir, tim), identitas kunjungan, angka (+SHU), temuan/rekomendasi per 4 aspek KKPKK, `follow_up_due_at` = LHP+90. Modul tindak lanjut & master taksonomi masih fase 3 |
| 2.5 | Snapshot data per triwulan | Sulit | ✅ Selesai | `CooperativePeriodSnapshot` + `PeriodSnapshotService` + aksi Filament / command `pimpinan:capture-period-snapshots`. Periode locked → dashboard `data_mode: snapshot` |
| 2.6 | Monitoring kinerja per triwulan | Sedang | 🟡 Sebagian | Menu `/pimpinan/monitoring` + coverage + **tren** anggota/volume/aset/modal vs triwulan sebelumnya (butuh snapshot dua periode). BA LHP penuh belum |

### 3. Pembinaan dan pengawasan

| No | Item | Tingkat | Status | Keterangan |
| --- | --- | --- | --- | --- |
| 3.1 | Master taksonomi | Mudah | 🟡 Sebagian | Enum `MonitoringAspect` (4 aspek) + form temuan bebas per aspek. Katalog jenis temuan resmi belum |
| 3.2 | Modul pembinaan & pengawasan | Sulit | 🟡 Sebagian | Menu Pembinaan + status TL + **bukti PDF (dinas/pembina)**. Upload dari portal koperasi belum |
| 3.3 | Rekap temuan, rekomendasi, & tindak lanjut | Sedang | 🟡 Sebagian | Agregat + drill-down + kolom/filter bukti. Upload koperasi belum |

Portal koperasi unggah bukti tindak lanjut = fase belakangan; MVP: dinas/pembina unggah di form monitoring.

### 4. KKPKK, pemetaan, dan prioritas

| No | Item | Tingkat | Status | Keterangan |
| --- | --- | --- | --- | --- |
| 4.1 | Modul penilaian KKPKK | Sedang | 🟡 **MVP dikunci** | **6 indikator** (centang dinas) + agregat `/pimpinan/kkpkk`. Full 55 komponen **ditunda** sampai dinas minta |
| 4.2 | Evaluasi kinerja & kepatuhan | Sulit | ⬜ Parkir | Predikat resmi / kepatuhan penuh — nunggu KKPKK 55 |

| 4.3 | Pemetaan kondisi 4 warna | Sulit | 🟡 Sebagian | Snapshot condition_* + filter; ekspor Excel kecamatan di Ringkasan |
| 4.4 | Daftar KDKMP prioritas intervensi | Sulit | 🟡 Sebagian | Alert + drill-down `Prioritas` / `Perlu Pembinaan` |

Aspek KKPKK resmi ada **4**, bukan 6 — Likuiditas, Rentabilitas, BOPO, Manajemen Aktiva dan Investasi, dan Jatidiri yang disebut di permintaan awal stakeholder semuanya adalah sub-komponen di dalam Aspek C (Kinerja Keuangan). Detail lengkap di bawah.

---

## Formulir monitoring on-site (BA LHP)

Sumber: `BA LHP DAN MONEV CSR ONSITE KDKMP.pdf` — format resmi Dinas Koperasi dan Usaha Mikro Kab. Tangerang, dipakai tim monev saat kunjungan lapangan ke tiap KDKMP. Ini definisi konkret "hasil monitoring" (item 2.4) dan "temuan/rekomendasi" (item 3.1–3.2), bukan rekaan.

**Berita Acara** (bukti kehadiran): tanggal, No. Surat Perintah, nama & alamat koperasi, daftar pengurus/pengawas yang hadir (nama + jabatan, s.d. 5 orang), tanda tangan Ketua Koperasi + Tim Monev (s.d. 4 orang).

**Identitas & Data Umum Koperasi** (snapshot per kunjungan) — field yang belum ada di skema `cooperatives` sekarang: Nomor PAD, Izin Usaha Simpan Pinjam, Bentuk Koperasi, Jenis Koperasi, NPWP, Jumlah Kantor Cabang, breakdown anggota Pria/Wanita, Nomor Rekening Bank. Plus Aset, Omzet, Modal Sendiri, SHU sebagai angka hasil kunjungan (boleh override manual sesuai [Prinsip](#prinsip) no. 5).

**Ruang lingkup monev = 4 aspek KKPKK**: Tata Kelola, Profil Risiko, Kinerja Keuangan, Permodalan — persis sama dengan aspek di [Formula KKPKK](#formula-kkpkk-non-ksp) di bawah, bukan kerangka terpisah.

**Realisasi RAB/Penggunaan & CSR** — tabel Anggaran vs Realisasi vs Capaian(%) per jenis usaha (Sembako, Pertanian, Peternakan, Perkebunan, Gas LPG). **Data baru, belum tercakup di 10 poin permintaan awal** — perlu dikonfirmasi apakah masuk scope portal pimpinan atau modul terpisah.

**Pokok-pokok temuan & saran-rekomendasi** — terstruktur per 4 aspek yang sama, masing-masing berisi poin temuan + saran. Ini taksonomi resmi untuk item 3.1 (master jenis temuan/rekomendasi), bukan bikin sendiri.

**Jadwal penyelesaian tindak lanjut**: **selambat-lambatnya 90 hari sejak Laporan Hasil Pengawasan (LHP) terbit.** Aturan pasti untuk status "terlambat" di item 3.2/3.3 — `due_at = tanggal_lhp + 90 hari`.

---

## Formula KKPKK (Non-KSP)

Sumber: `KKPKK Non KSP I dan II REV.xlsx`, sheet `KKHP` (kertas kerja) dan `OHP` (opini hasil penilaian). Ini rumus resmi "Kertas Kerja Pemeriksaan Kesehatan KSP/USP Koperasi" — bukan hasil reka-reka.

**4 aspek dengan bobot resmi:**

| Aspek | Bobot | Cakupan | Jumlah komponen |
| --- | --- | --- | --- |
| A. Tata Kelola | 30% | Prinsip Koperasi, Kelembagaan, Manajemen Koperasi | 17 |
| B. Profil Risiko | 15% | Risiko Inheren, Kualitas Penerapan Manajemen Risiko | 12 |
| C. Kinerja Keuangan | 40% | Rentabilitas, Efisiensi (BOPO), Likuiditas, Manajemen Aktiva & Investasi, Pertumbuhan, Jatidiri | 23 |
| D. Permodalan | 15% | Kecukupan Permodalan, Kecukupan Pengelolaan Permodalan | 3 |

Total 55 komponen, bobot 30+15+40+15 = 100%.

**Rumus per komponen:**

```

Nilai Kredit 1–4 (dari tabel ambang batas rasio komponen) → Skor% = (5 − NilaiKredit) / 4 × 100

```

**Rumus skor akhir:**

```

Skor Akhir = 0.30×SkorTataKelola + 0.15×SkorProfilRisiko + 0.40×SkorKinerja + 0.15×SkorPermodalan

```

**Predikat akhir** (skala berbeda dari kategori per-komponen — jangan tertukar):

| Skor Akhir | Predikat |
| --- | --- |
| < 51 | Dalam Pengawasan Khusus |
| 51–65 | Dalam Pengawasan |
| 66–79 | Cukup Sehat |
| ≥ 80 | Sehat |

Kategori per-komponen individual (level rasio, beda dari predikat akhir di atas): **Sehat / Cukup Sehat / Kurang Sehat / Tidak Sehat**, masing-masing komponen punya tabel ambang batas sendiri (mis. ROA: X≥7 Sehat, 5<X<7 Cukup Sehat, 3<X<5 Kurang Sehat, <3 Tidak Sehat).

**Karakter data campuran:**

- **~21 komponen kuantitatif** (ROA, ROE, BOPO, likuiditas, dst.) — dihitung dari angka neraca/laba-rugi riil.
- **~34 komponen kualitatif** (mis. "Keanggotaan bersifat terbuka", "Pengawasan Pengurus dan Pengawas") — judgment petugas monev, tidak ada rumus.

**Asumsi kerja** (belum dikonfirmasi dinas, dipakai untuk lanjut desain — lihat [Keputusan yang masih perlu dikunci](#keputusan-yang-masih-perlu-dikunci) poin 4):

1. File "Non KSP REV" ini acuan utama untuk semua KDKMP (mayoritas koperasi serba-usaha, bukan simpan-pinjam murni). Ambang batas & bobot disimpan sebagai **data**, bukan hardcode — supaya varian KSP (kalau ada) tinggal jadi versi data tambahan.
2. Komponen kualitatif: petugas pilih **Kategori** langsung (Sehat/Cukup Sehat/Kurang Sehat/Tidak Sehat) + catatan bebas — bukan input angka persen yang seolah presisi padahal subjektif.
3. Sumber angka kuantitatif ikut [Prinsip](#prinsip) no. 5: `system` (dihitung dari `journal_entries`/`chart_of_accounts` kalau koperasi aktif pembukuan) atau `manual` (input petugas kalau belum), dengan flag sumber — tidak pernah ditampilkan 0 untuk data yang belum ada.

---

## Aturan klasifikasi 4 warna (draft MVP)

Dimensi dihitung terpisah. Label gabungan memakai **worst-wins** (bukan rata-rata):

| Label | Makna | Aturan kerja (MVP) |
| --- | --- | --- |
| Prioritas | Intervensi segera | `BelumAkun` **atau** rekomendasi overdue **atau** kinerja MVP kategori Tidak Sehat / skor &lt; 51 |
| Perlu pembinaan | Ada permasalahan | `AkunBelumPakai` **atau** rekomendasi open **atau** kategori Kurang Sehat / skor 51–65 |
| Cukup | Masih perlu pendampingan | `PakaiSebagian` **atau** kategori Cukup Sehat / skor 66–79 **atau** dokumen wajib belum lengkap |
| Baik | Aman | `PakaiAktif` + (kinerja Sehat/skor ≥80 jika sudah dinilai) + tidak ada TL open + dokumen lengkap |

Implementasi: `ConditionClassification` + `ConditionClassificationService`. Rumus final tetap bisa dikunci ulang bersama dinas.

---

## Halaman depan pimpinan

Urutan layar:

1. Kondisi (berapa, di mana, status)
2. Alert (siapa harus diintervensi)
3. Tren triwulan (naik/turun)
4. Tindak lanjut tertunggak
5. Sebaran kecamatan

**KONDISI KDKMP**

- Total KDKMP (target 274)
- Aktif / belum aktif
- Perlu pembinaan / prioritas pengawasan
- Total volume usaha
- % kinerja baik / % kinerja menurun
- Jumlah pengurus & pengawas yang sudah punya akun
- Tindak lanjut pengawasan yang belum selesai
- Jumlah pembinaan yang sudah dilaksanakan dinas

**PERINGATAN**

- N KDKMP prioritas intervensi segera
- N KDKMP perlu pembinaan
- N rekomendasi belum ditindaklanjuti
- N KDKMP belum pelaporan periode berjalan

---

## Fondasi teknis (wajib sebelum menu hidup)

Dikerjakan di awal, bukan fitur yang dilihat pimpinan, tapi menahan semua layar:

| Item | Status | Isi |
| --- | --- | --- |
| Role & permission | ✅ Selesai (MVP) | `pimpinan` (read seluruh kabupaten) · `pembina` (input monitoring/dokumen). Tidak ada role camat |
| Master periode | ✅ Selesai | `ReportingPeriod` + CRUD + filter dashboard + aksi Ambil/Kunci Snapshot |
| Scope wilayah | ✅ Tidak diperlukan | Pimpinan dinas melihat **semua** KDKMP kabupaten. Filter kecamatan di dashboard = alat slice, bukan ACL per user |
| Kontrak metrik | ✅ Selesai | `App\Enums\SystemUsageLevel` + `SystemUsageService` — satu definisi, dipakai tabel & dashboard |
| Service agregasi KDKMP | ✅ Selesai | `KdkmpOverviewService`, `PeriodSnapshotService`, `MonitoringOverviewService` |
| Kunci periode | ✅ Selesai | `ReportingPeriodPolicy` + capture snapshot (Filament / `pimpinan:capture-period-snapshots --lock`) |
| Test kontrak angka | 🟡 Berlanjut | `tests/Feature/Pimpinan/*`, `ReportingPeriodTest`, `CooperativeDocumentTest`, `CooperativeMonitoringTest` |

---

## Urutan pengerjaan

| Fase | Isi | Status | Nilai |
| --- | --- | --- | --- |
| 0 | Kunci definisi: arti aktif, dokumen wajib, threshold pemakaian, rumus KKPKK, master temuan | 🟡 Sebagian — usage & KKPKK rumus pasti; dokumen wajib (6 jenis asumsi), master periode (model ada), master temuan belum | Kontrak angka |
| 1 | Portal + profil + pemakaian sistem + alert + indikator dokumen | 🟡 ~75% — dashboard & profil jalan; drill-down, filter periode, alert belum lapor belum | Cepat terlihat |
| 2 | Monitoring triwulan + snapshot tren anggota/omset/aset/modal | 🟡 ~80% — snapshot + tren coverage Monitoring jalan; BA LHP penuh belum | Perbandingan periode hidup |
| 3 | Siklus pembinaan/pengawasan + tindak lanjut | 🟡 Status TL + bukti PDF dinas/pembina; upload koperasi belum | Alert rekomendasi tertunggak |
| 4 | KKPKK + kategori sehat | 🟡 MVP 6 indikator kinerja; predikat resmi 55 komponen belum | Evaluasi resmi |
| 5 | Klasifikasi 4 warna + antrian prioritas + laporan kecamatan | 🟡 snapshot `condition_*` + Excel kecamatan; KKPKK penuh belum | Sistem berbasis data |

Fase 5 di belakang karena memakan hasil fase 1–4. Kalau dipaksa di awal, labelnya akan manual lagi.

Skeleton UI portal boleh mulai di fase 1. Jangan isi kartu dengan angka palsu.

---

## Keputusan yang masih perlu dikunci

1. ~~Siapa pengguna: hanya pimpinan dinas, atau juga camat (data ter-filter wilayah)?~~ **Terkunci (10 Sep 2026):** hanya **pimpinan dinas koperasi** — monitor seluruh KDKMP di kabupaten. **Tidak ada role camat**; filter kecamatan = slice UI saja.
2. Master 274 dari mana, dan siapa menandai KDKMP yang belum onboard?
3. ~~”Sudah dimonitor” = ada form hasil kunjungan, atau cukup koperasi pernah disentuh di periode itu?~~ **Terjawab** — lihat [Formulir monitoring on-site](#formulir-monitoring-on-site-ba-lhp). “Sudah dimonitor” = ada Berita Acara + Laporan Hasil Pengawasan (LHP) tersimpan untuk periode itu.
4. ~~KKPKK: rumus resmi + ambang batas; dihitung dari sistem atau diinput petugas?~~ **Terjawab + MVP dikunci (10 Sep 2026)** — rumus resmi ada di [Formula KKPKK](#formula-kkpkk-non-ksp); portal memakai **MVP 6 indikator** saja. Full 55 komponen / predikat resmi **parkir** sampai dinas minta.
5. Daftar dokumen wajib untuk “% data lengkap”.
6. Omset: hanya yang tercatat di SIMERAHPUTIH, atau boleh input manual hasil monitoring?
7. Apakah koperasi boleh mengisi bukti tindak lanjut, atau hanya dinas? **MVP terkunci: hanya dinas/pembina** (form monitoring). Upload dari portal koperasi = fase belakangan (tidak wajib sekarang).

Poin 2, 5, 6 masih perlu dikunci bareng dinas sebelum fase yang bergantung padanya dikerjakan.

---

## Pemetaan permintaan stakeholder

| Poin | Menu pimpinan | Status | Penunjang yang belum ada |
| --- | --- | --- | --- |
| 1 Profil & kondisi | 1.2 | ✅ Selesai | — |
| 2 Monitoring kinerja | 2.6 | 🟡 Sebagian | Coverage + tren snapshot ✅; BA LHP penuh belum |
| 3 Evaluasi KKPKK | 4.1–4.2 | 🟡 **MVP dikunci** | 6 indikator ✅; 55 komponen parkir |
| 4 Hasil pembinaan | 3.3 | 🟡 Sebagian | daftar + status + bukti PDF (dinas) |
| 5 Pemetaan 4 warna | 4.3 | 🟡 Sebagian | worst-wins + snapshot + Excel; KKPKK penuh ⬜ |
| 6 Prioritas intervensi | 4.4 | 🟡 Sebagian | antrian via filter kondisi + menu Pembinaan |
| 7 Pengendalian tindak lanjut | 3.3 | 🟡 Sebagian | status + bukti; upload koperasi belum |
| 8 Dokumentasi & arsip | 2.3 + profil 1 KDKMP | 🟡 Sebagian | Profil ✅; indikator dashboard 🟡; upload via role `pembina` ✅ |
| 9 Dashboard manajerial | 1.3 | 🟡 Sebagian | Kartu + filter + drill-down; alert belum akun & belum lapor; 2 alert nunggu fase 3–5 |
| 10 Pelaporan kinerja | 1.4 | 🟡 Sebagian | halaman Laporan + Excel ringkas; laporan keuangan formal penuh belum |

Sumber formula & format input untuk poin 2–4 sekarang tersedia — lihat [Formulir monitoring on-site](#formulir-monitoring-on-site-ba-lhp) dan [Formula KKPKK](#formula-kkpkk-non-ksp).

---

## Referensi implementasi (code)

| Area | Path |
| --- | --- |
| Panel | `app/Providers/Filament/PimpinanPanelProvider.php` |
| Dashboard | `app/Filament/Pimpinan/Pages/Dashboard.php` |
| Monitoring | `app/Filament/Pimpinan/Pages/MonitoringOverview.php` |
| Klasifikasi 4 warna | `ConditionClassification`, `ConditionClassificationService`, `DistrictConditionReportService` |
| Pembinaan | `app/Filament/Pimpinan/Pages/PembinaanOverview.php`, `PembinaanOverviewService` |
| KKPKK | `app/Filament/Pimpinan/Pages/KkpkkOverview.php`, `KkpkkOverviewService` |
| Widget | `app/Filament/Pimpinan/Widgets/PimpinanOverview.php`, `resources/views/filament/pimpinan/widgets/overview.blade.php` |
| Agregasi | `app/Services/Pimpinan/KdkmpOverviewService.php`, `SystemUsageService.php`, `MonitoringOverviewService.php`, `PeriodSnapshotService.php` |
| Snapshot | `app/Models/CooperativePeriodSnapshot.php`, command `pimpinan:capture-period-snapshots` |
| Laporan | `app/Filament/Pimpinan/Pages/LaporanOverview.php`, `LaporanRingkasService` |
| Drill-down | `app/Support/Pimpinan/CooperativeDrilldownUrl.php` + filter di `CooperativesTable` |
| Periode | `app/Models/ReportingPeriod.php`, `app/Filament/Resources/ReportingPeriods/` |
| Dokumen | `app/Models/CooperativeDocument.php`, `CooperativeDocumentType.php`, `DocumentsRelationManager` |
| Monitoring | `app/Models/CooperativeMonitoring.php`, `CooperativeMonitoringFinding.php`, `MonitoringsRelationManager`, `App\Enums\MonitoringAspect`, `FollowUpStatus` |
| Role pimpinan | `database/seeders/PimpinanRoleSeeder.php` |
| Role pembina | `database/seeders/PembinaRoleSeeder.php` |
| User demo | `database/seeders/UserSeeder.php` (`pimpinan@`, `pembina@`) |
| Test | `tests/Feature/Pimpinan/*`, `ReportingPeriodTest.php` |

---

## Slice berikutnya (disarankan)

Stream B portal pimpinan untuk MVP sudah cukup. Urutan lanjut:

1. **Persist matching (opsi B)** — `member_id` + rematch setelah sync — hanya jika perlu audit/manual.
2. **Upload bukti TL dari portal koperasi** — opsional.
3. ~~Perluas KKPKK 55 komponen~~ — **parkir**; hanya jika dinas menambah indikator / minta predikat resmi.

**Keputusan produk (10 Sep 2026):** KKPKK **MVP 6 indikator saja** untuk sementara. Cukup sebagai input dimensi kinerja di klasifikasi 4 warna; predikat sehat resmi 55 komponen tidak dikerjakan dulu.

**Asumsi matching pengurus (10 Sep 2026):** NIK + koperasi = kunci; tidak auto-create member; “onboard” = punya akun; resolve on-read (slice E) tanpa FK.

**Selesai baru-baru ini:** laporan ringkas (poin 10); matching pengurus badge (slice E); upload bukti TL (dinas/pembina); snapshot klasifikasi + ekspor Excel; pemetaan 4 warna; drill-down Pembinaan; 6 indikator kinerja; status TL; form monitoring halaman penuh + prefill.

---

## Yang tidak dikerjakan di MVP

- Mengganti dashboard superadmin operasional
- Membangun mesin laporan terpisah dari dashboard
- Portal koperasi unggah bukti tindak lanjut (fase belakangan; MVP: dinas/pembina)
- **KKPKK 55 komponen / predikat sehat resmi** — parkir sampai dinas minta
- Satu Resource API untuk semua konteks (ikuti konvensi Resource per konteks jika kelak ada API)

Last updated: 10 September 2026 — KKPKK MVP dikunci; bukti TL dinas; pimpinan = seluruh kabupaten (tanpa camat). Roadmap terpusat: [roadmap.md](./roadmap.md).
