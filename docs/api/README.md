# Dokumentasi API

Index dokumentasi API aplikasi koperasi setelah standarisasi kontrak.

Referensi lengkap dan interaktif (OpenAPI): [openapi.md](./openapi.md).

## Mulai di sini (fondasi)

Baca berurutan sebelum modul bisnis:

1. [Overview](./_conventions/overview.md) — base URL, auth, envelope
2. [Error handling](./_conventions/error-handling.md) — field `code`, validasi
3. [Pagination](./_conventions/pagination.md) — `meta.pagination` + `links`
4. [Versioning](./_conventions/versioning.md) — `/api/v1` vs legacy `/api`
5. [Idempotency](./_conventions/idempotency.md) — header `Idempotency-Key`

## Base URL

```text
http://127.0.0.1:8000/api/v1
```

Legacy (deprecated): `http://127.0.0.1:8000/api`

## Auth ringkas

```http
Authorization: Bearer {access_token}
Accept: application/json
```

## Roadmap dokumentasi modul

| Urutan | Modul | Target path | Status |
| --- | --- | --- | --- |
| 1 | Auth | [`auth/README.md`](./auth/README.md) | ✅ Selesai |
| 2 | Savings | [`savings/README.md`](./savings/README.md) | ✅ Selesai |
| 3 | Program Tabungan | [`program-tabungan/README.md`](./program-tabungan/README.md) | ✅ Selesai |
| 4 | Marketplace / Order / Cart | [`marketplace/README.md`](./marketplace/README.md) | ✅ Selesai |
| 5 | Loan | [`loan/README.md`](./loan/README.md) | ✅ Selesai |
| 6 | Member | [`member/README.md`](./member/README.md) | ✅ Selesai |
| 7 | Report | [`report/README.md`](./report/README.md) | ✅ Selesai |
| 8 | Courier | [`courier/README.md`](./courier/README.md) | ✅ Selesai |
| 9 | Article | [`article/README.md`](./article/README.md) | ✅ Selesai |
| 10 | Geocoding | [`geocoding/README.md`](./geocoding/README.md) | ✅ Selesai |
| 11 | Payment | [`payment/README.md`](./payment/README.md) | ✅ Selesai |
| 12 | Cooperative | [`cooperative/README.md`](./cooperative/README.md) | ✅ Selesai |

## Modul siap pakai

- [Auth](./auth/README.md) — login, register, profil, OTP, verifikasi anggota, lokasi/koperasi
- [Savings](./savings/README.md) — jenis simpanan, rekening, transaksi, tagihan, setoran, penarikan
- [Program Tabungan](./program-tabungan/README.md) — jenis, paket, rekening, tagihan, deposit cicilan
- [Marketplace](./marketplace/README.md) — toko, produk, kategori, keranjang, pesanan
- [Loan](./loan/README.md) — jenis, pengajuan, jadwal, pembayaran angsuran
- [Member](./member/README.md) — alamat, rekening bank, resign, SHU, notifikasi
- [Report](./report/README.md) — feed transaksi anggota
- [Courier](./courier/README.md) — profil, pesanan, wallet, bank, FCM, edukasi
- [Article](./article/README.md) — berita/artikel publik
- [Geocoding](./geocoding/README.md) — alamat ↔ koordinat
- [Payment](./payment/README.md) — metode bayar & sesi VA ([detail gateway](./payment/gateway.md))
- [Cooperative](./cooperative/README.md) — informasi koperasi: profil, dokumen, pengurus, simpanan, anggota
- [_conventions/](./_conventions/overview.md) — kontrak envelope, error `code`, pagination, versioning, idempotency

## Integrasi eksternal

- [Payment Gateway / VA BTN](./payment/gateway.md) — panduan FE multi-VA & polling
- [SIMKOPDES](../integrations/simkopdes/README.md)

## Changelog

Perubahan dokumentasi: [../CHANGELOG.md](../CHANGELOG.md)

---

**Last updated:** 22 Juli 2026  
**API kanonik:** `/api/v1`
