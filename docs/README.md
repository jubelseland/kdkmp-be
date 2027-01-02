# Dokumentasi KDMP

Hub dokumentasi proyek Koperasi Digital Management Platform.

## API (mobile / client)

Dokumentasi kontrak API kanonik (`/api/v1`): **[api/README.md](./api/README.md)**

Ringkas modul: Auth, Savings, Program Tabungan, Marketplace, Loan, Member, Report, Courier, Article, Geocoding, Payment, plus [_conventions/](./api/_conventions/overview.md).

Konvensi terkait:

- [Error handling](./api/_conventions/error-handling.md)
- [Overview API](./api/_conventions/overview.md)

Uji manual (Bruno): [bruno/README.md](./bruno/README.md)

## Produk

- [Roadmap produk](./product/roadmap.md) — urutan pengerjaan terpusat (portal, pimpinan, identitas, API)
- [Alur belanja kredit anggota](./product/alur-belanja-kredit-anggota.md) — ringkas: tujuan, alur fase 1–3, dan link layar
- [Belanja kredit anggota](./product/belanja-kredit-anggota.md) — lengkap: limit, kredit di kasir, pelunasan (tunai, transfer, potong simpanan sukarela), kartu & umur piutang
- [Konsinyasi](./product/titipan-anggota.md) — supplier, barang titipan, titip masuk, penjualan di kasir, hitung sisa, retur, pembayaran penitip, dan laporan
- [Portal pimpinan KDKMP](./product/portal-pimpinan.md) — spesifikasi detail portal eksekutif (monitoring, KKPKK, pembinaan, pemetaan)

## Panduan pengembangan

- [Contributing](./CONTRIBUTING.md) — konvensi kontribusi & struktur
- [Workflow fitur baru](./guides/workflow.md) — branch sampai merge
- [Code structure](./guides/code-structure.md) — organisasi domain di codebase

## Integrasi eksternal

- [SIMKOPDES](./integrations/simkopdes/README.md) — spesifikasi & status implementasi
  - [Uji lokal](./integrations/simkopdes/uji-lokal.md)
  - [Persiapan UAT](./integrations/simkopdes/uat-persiapan.md)

## UAT & security

- [UAT portal pimpinan](./uat/portal-pimpinan.md) — checklist berurutan: input dinas → menu pimpinan → laporan
- [UAT multi satuan POS](./uat/multi-satuan-pos.md)
- [Security headers](./security/headers.md)
- [Security file upload](./security/file-upload.md)

## Changelog dokumentasi

Perubahan penting pada docs: [CHANGELOG.md](./CHANGELOG.md)

---

**API kanonik:** `/api/v1`  
**Last updated:** 2 September 2026
