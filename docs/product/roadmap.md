# Roadmap produk SIMERAHPUTIH

Dokumen **ringkas terpusat** untuk urutan pengerjaan produk. Detail teknis per modul ada di dokumen turunan (link di bawah).

Legenda: ✅ selesai · 🟡 sebagian · ⬜ belum · 🔜 slice berikutnya (disarankan)

Last updated: 10 September 2026

---

## Arsitektur portal (keputusan produk)

| Portal | Path | Pengguna | Peran |
| --- | --- | --- | --- |
| Ops | `/ops` | `affiliation = ops` | Operasional platform, definisi role (Shield), backup |
| Dinas | `/superadmin`, `/superadmin-umum` | `affiliation = dinas` | Input monitoring, verifikasi, master data lintas koperasi |
| Pimpinan | `/pimpinan` | `affiliation = pimpinan` (+ ops untuk dukungan) | Read-only eksekutif: **seluruh** KDKMP kabupaten (bukan camat / filter ACL wilayah) |
| Koperasi KDKMP | `/admin` | Pengelola koperasi Merah Putih | Operasional harian 1 koperasi (tenant) |
| Koperasi umum | `/koperasi` | Pengelola koperasi umum | Operasional harian 1 koperasi (tenant) |

**Prinsip:** input dinas di workspace dinas; pimpinan hanya baca + intelijen. Jangan duplikasi mesin hitung antara dashboard dan laporan.

---

## Stream A — Identitas pengguna & anggota

Satu orang = anggota + akun login + jabatan/role (bukan dua email terpisah).

| Item | Status | Catatan |
| --- | --- | --- |
| Portal & affiliation (`ops`, `dinas`, `pimpinan`, `cooperative`) | ✅ | `UserDirectory`, panel providers, test akses panel |
| Role katalog global + assignment tenant | ✅ | `PermissionTeam`, `SetPermissionTeam`; pivot `0` vs `cooperative_id` |
| Tautan anggota ↔ akun pengelola | ✅ | `MemberUserAccountService`, form 3 mode, `GrantManagerAccessAction`, `members.user_id` unique |
| Tautan pengurus SIMKOPDES ↔ anggota (NIK) | 🟡 | Resolve on-read + badge tab Pengurus (`OfficialMatchingService`); tanpa FK persist |

---

## Stream B — Portal pimpinan KDKMP

Detail lengkap: **[portal-pimpinan.md](./portal-pimpinan.md)**

### Fase & status

| Fase | Isi | Status |
| --- | --- | --- |
| 0 | Kontrak angka (usage level, KKPKK rumus, dokumen wajib, periode) | 🟡 |
| 1 | Portal + profil + pemakaian sistem + dashboard + arsip sederhana | 🟡 ~90% |
| 2 | Monitoring triwulan + snapshot + tren | 🟡 ~80% |
| 3 | Pembinaan, temuan, tindak lanjut (BA LHP) | 🟡 drill-down daftar |
| 4 | KKPKK + predikat sehat | 🟡 **6 indikator dikunci** — 55 komponen ditunda |
| 5 | Pemetaan 4 warna + prioritas + laporan | 🟡 snapshot + Excel |

### Sudah jalan di code

- Panel `/pimpinan`, role `pimpinan`, menu **Ringkasan**, **Monitoring**, **Pembinaan**, **KKPKK**, **Laporan**, **Data Koperasi**
- **Laporan ringkas** — filter periode/kecamatan + unduh Excel multi-sheet (`LaporanRingkasService`)
- **6 indikator kinerja** (ROA, ROE, kemandirian, BOPO, kas/bank, current ratio) — input dinas, agregat di `/pimpinan/kkpkk` (**cukup untuk portal pimpinan**; predikat 55 komponen ditunda sampai dinas minta)
- Form monitoring BA LHP + status TL open/done/overdue + bukti PDF (dinas/pembina)
- Snapshot triwulan + tren Monitoring + klasifikasi 4 warna di snapshot
- Menu Pembinaan: agregat + **drill-down daftar rekomendasi** (filter status/aspek/bukti, link profil)

### 🔜 Slice berikutnya

1. Persist `member_id` + rematch setelah sync SIMKOPDES (opsi B) — hanya jika perlu audit/manual
2. Upload bukti TL dari portal koperasi (opsional; saat ini hanya dinas/pembina)
3. ~~Perluas KKPKK 55 komponen~~ — **parkir**; hanya jika dinas menambah indikator / minta predikat resmi

### Baru selesai

- **Laporan ringkas (poin 10)** — `/pimpinan/laporan` + Excel; menutup gap requirement stakeholder untuk “Tampilkan kondisi Kecamatan X Triwulan Y”
- **Matching pengurus SIMKOPDES ↔ anggota (slice E)** — badge SIMERAHPUTIH di tab Pengurus (Belum anggota / Anggota tanpa akun / Punya akun); `OfficialMatchingService` join NIK
- **Upload bukti tindak lanjut (dinas/pembina)** — PDF per rekomendasi; wajib saat status Selesai; tampil di menu Pembinaan
- **Snapshot klasifikasi 4 warna + ekspor Excel kecamatan** — kolom `condition_*` di `cooperative_period_snapshots`; dashboard baca snapshot saat locked; tombol ekspor di Ringkasan
- **Pemetaan 4 warna** — `ConditionClassification` + mesin worst-wins; kartu & alert; filter drill-down
- **Drill-down daftar rekomendasi** di menu Pembinaan
- **Skor 6 indikator kinerja**
- Status tindak lanjut open/done (+ overdue dihitung)
- Form BA LHP (halaman penuh + prefill), snapshot tren, role pembina

---

## Stream C — Integrasi SIMKOPDES

Detail: **[integrations/simkopdes/README.md](../integrations/simkopdes/README.md)**

Sinkron data master koperasi, pengurus, kegiatan usaha. Prioritas bisnis Fase 4→9 di doc integrasi. Matching pengurus ke anggota (NIK) masuk Stream A.

---

## Stream D — API mobile

Detail: **[api/README.md](../api/README.md)**

Migrasi modul ke kontrak API seragam (pagination, error `code`, Resource + eager load) — lihat `.cursor/rules/api-conventions.mdc` untuk urutan modul.

---

## Dokumen terkait

| Topik | File |
| --- | --- |
| Portal pimpinan (spesifikasi + BA LHP + KKPKK) | [portal-pimpinan.md](./portal-pimpinan.md) |
| SIMKOPDES | [integrations/simkopdes/README.md](../integrations/simkopdes/README.md) |
| API | [api/README.md](../api/README.md) |
| Changelog produk | [CHANGELOG.md](../CHANGELOG.md) |

---

## Cara pakai roadmap ini

1. **Pilih stream** yang sedang dikerjakan (biasanya B untuk dashboard pimpinan).
2. Buka **dokumen detail** stream tersebut.
3. Ambil **slice 🔜** — ukuran 1 PR, jangan big-bang.
4. Setelah merge, **update status** di dokumen detail dan baris fase di file ini.
