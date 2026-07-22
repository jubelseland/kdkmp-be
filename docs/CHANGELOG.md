# 📝 Changelog

Semua perubahan penting pada dokumentasi API akan didokumentasikan di file ini.

Format berdasarkan [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
dan project ini mengikuti [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

-   **API Auth modul** — Dokumentasi tunggal di [`docs/api/auth/README.md`](./api/auth/README.md) (login, OTP, verifikasi, lokasi). File lama `authentication.md` dan `API_FORGOT_PASSWORD.md` dihapus agar tidak double.
-   **API conventions v1** — Fondasi dokumentasi kontrak seragam di [`docs/api/_conventions/`](./api/_conventions/):
    -   Overview (`/api/v1`, envelope, auth)
    -   Error handling berbasis `code`
    -   Pagination `meta.pagination` + `links`
    -   Versioning `/api/v1` vs legacy `/api`
    -   Idempotency-Key untuk mutasi finansial
-   **Payment Gateway VA BTN (multi-VA dinamis)** — Integrasi Virtual Account SNAP BTN untuk pembayaran otomatis:
    -   Metode pembayaran `payment_mode: automatic` + `type: virtual_account`
    -   Create VA per sesi transaksi (simpanan, tagihan wajib, cicilan, order, program)
    -   Multi-VA: VA primary dari member + VA dynamic jika masih ada pending
    -   Callback bank `POST /api/snap/v1/transfer-va/payment` (trxId-first + idempotency)
    -   Polling FE `GET /api/payments/gateway/sessions/{session}`
    -   Scheduled expire session pending (`payments:expire-gateway-sessions`)
    -   Dokumentasi FE: [`docs/api/payment-gateway.md`](./api/payment-gateway.md)
-   Field `payment_mode` pada response `GET /api/payment-methods`
-   Objek instruksi bayar di response create transaksi:
    -   `data.payment` (savings, obligations, orders, program)
    -   `data.payment_instruction` (loan payments — karena `payment` sudah dipakai objek cicilan)

### Changed

-   Base URL dokumentasi kanonik digeser ke `/api/v1` ([`docs/api/README.md`](./api/README.md), [`docs/README.md`](./README.md))
-   Dokumentasi [`payment-methods.md`](./api/payment-methods.md) — type `virtual_account`, field `payment_mode`
-   Dokumentasi [`savings.md`](./api/savings.md), [`loan-payments.md`](./api/loan-payments.md), [`marketplace.md`](./api/marketplace.md) — contoh response VA untuk FE

### Planned

-   Dokumentasi modul bertahap (Auth → Savings → Program → Marketplace → Loan → Member → Report → Courier → Article → Geocoding → Payment)
-   **QRIS BTN** — Channel pembayaran otomatis tambahan

---

## [2.0.0] - 2025-11-05

### Changed

-   **BREAKING:** Reorganized folder structure from flat to domain-based organization
-   Controllers moved to domain folders: `app/Http/Controllers/Api/{Domain}/`
-   Resources moved to domain folders: `app/Http/Resources/{Domain}/`
-   Updated all namespaces and import statements
-   Updated routes file with organized imports by domain

### Added

-   New documentation: `CODE_STRUCTURE.md` - Complete guide to folder organization
-   Domain-based folder structure for better code organization
-   6 business domains: Auth, Loan, Order, Saving, Store, Member
-   Updated `CONTRIBUTING.md` with new code structure information

### Migration Guide

**Before:**
```php
use App\Http\Controllers\Api\LoanController;
use App\Http\Resources\LoanResource;
```

**After:**
```php
use App\Http\Controllers\Api\Loan\LoanController;
use App\Http\Resources\Loan\LoanResource;
```

**Steps:**
1. Update all imports in your code
2. Run `php artisan optimize:clear` to clear cache
3. Test all endpoints

---

## [1.0.0] - 2024-10-24

### Added

-   **Authentication API** - Endpoint login, logout, register, profile
-   **Member Verification API** - Verifikasi anggota dengan upload dokumen
-   **Location Data API** - Data provinsi, kabupaten, kecamatan, kelurahan, koperasi
-   **Savings API (Fase 1)** - Informasi tabungan, daftar rekening, detail rekening, total saldo
-   **Postman Setup Guide** - Panduan lengkap setup Postman collection
-   **Error Handling Guide** - Dokumentasi error handling dan response format
-   **API Documentation Structure** - Struktur dokumentasi yang terorganisir

### Changed

-   **File Structure** - Memecah dokumentasi menjadi file-file terpisah untuk kemudahan maintenance
-   **Response Format** - Standardisasi response format dengan success, message, data
-   **Error Messages** - Semua pesan error dalam bahasa Indonesia
-   **File Upload Limit** - Meningkatkan batas upload file dari 2MB menjadi 5MB

### Fixed

-   **Token Management** - Perbaikan handling token di Postman scripts
-   **Data Formatting** - Perbaikan format angka dengan dual format (formatted & raw)
-   **Validation Rules** - Perbaikan validasi untuk semua endpoint

### Security

-   **Authentication** - Implementasi Laravel Sanctum untuk token-based authentication
-   **Data Isolation** - Isolasi data per koperasi
-   **File Upload** - Validasi file upload dengan batas ukuran dan tipe file

---

## 📋 Version History

| Version    | Date       | Description                                                          |
| ---------- | ---------- | -------------------------------------------------------------------- |
| Unreleased | 2026-07-16 | Payment Gateway VA BTN multi-dinamis + dokumentasi FE                |
| 2.0.0      | 2025-11-05 | Major refactoring: Domain-based folder structure & code organization |
| 1.0.0      | 2024-10-24 | Initial release dengan Authentication dan Savings API Fase 1         |

---

## 🎯 Roadmap

### Q3 2026

-   [x] Payment Gateway VA BTN (multi-VA dinamis)
-   [ ] QRIS BTN
-   [ ] Daftarkan callback URL publik ke BTN (production)

### Ongoing

-   [ ] Reports API
-   [ ] Notifications API

---

## 📞 Support

Untuk pertanyaan tentang changelog atau dokumentasi:

-   Email: dev@koperasi.com
-   Documentation: [docs/README.md](./README.md)
-   Issues: GitHub Issues

---

**Last Updated:** 16 Juli 2026
