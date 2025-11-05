# 📝 Changelog

Semua perubahan penting pada dokumentasi API akan didokumentasikan di file ini.

Format berdasarkan [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
dan project ini mengikuti [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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

## [Unreleased]

### Planned

-   **Savings API (Fase 2)** - Transaksi setoran, riwayat transaksi
-   **Savings API (Fase 3)** - Simpanan wajib, penarikan tabungan
-   **Reports API** - Laporan tabungan, statistik
-   **Notifications API** - Notifikasi dan reminder

---

## 📋 Version History

| Version | Date       | Description                                                                |
| ------- | ---------- | -------------------------------------------------------------------------- |
| 2.0.0   | 2025-01-27 | Major refactoring: Domain-based folder structure & code organization       |
| 1.0.0   | 2024-10-24 | Initial release dengan Authentication dan Savings API Fase 1               |

---

## 🎯 Roadmap

### Q4 2024

-   [ ] Savings API Fase 2 (Transaksi Setoran)
-   [ ] Savings API Fase 3 (Simpanan Wajib & Penarikan)
-   [ ] Reports API
-   [ ] Notifications API

### Q1 2025

-   [ ] Loans API
-   [ ] Products API
-   [ ] Orders API
-   [ ] Payment API

---

## 📞 Support

Untuk pertanyaan tentang changelog atau dokumentasi:

-   Email: dev@koperasi.com
-   Documentation: [docs/README.md](./README.md)
-   Issues: GitHub Issues

---

**Last Updated:** October 24, 2024
