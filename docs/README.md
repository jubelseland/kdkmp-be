# 📚 Dokumentasi API Koperasi

Selamat datang di dokumentasi API untuk sistem koperasi. Dokumentasi ini mencakup semua endpoint yang tersedia untuk integrasi mobile application.

## 🚀 Quick Start

### Base URL

```
http://127.0.0.1:8000/api/v1
```

> Legacy `/api` masih tersedia tetapi deprecated. Lihat [api/_conventions/versioning.md](./api/_conventions/versioning.md).

### Authentication

Semua API (kecuali login dan register) memerlukan Bearer Token:

```
Authorization: Bearer {access_token}
```

## 📋 Daftar Dokumentasi

### 🔐 [Authentication API](./api/auth/README.md)

-   Login/Logout pengguna
-   Registrasi anggota baru
-   Profil pengguna
-   Verifikasi anggota
-   Reset password (OTP)
-   Data lokasi untuk registrasi

### 🏦 [Savings API](./api/savings.md)

-   Informasi tabungan
-   Daftar rekening tabungan
-   Detail rekening
-   Total saldo

### 🏧 [Payment Gateway / VA BTN](./api/payment-gateway.md)

-   Instruksi Virtual Account untuk FE
-   Polling status sesi pembayaran
-   Multi-VA (primary & dynamic)

### 📱 [Postman Setup](./api/postman-setup.md)

-   Environment variables
-   Pre-request scripts
-   Test scripts
-   Collection setup

### 🎯 [Error Handling](./api/error-handling.md)

-   Error response format
-   HTTP status codes
-   Common error messages

### 🔗 [Integrasi SIMKOPDES (pusat)](./SIMKOPDES_INTEGRASI.md)

-   Spesifikasi API, status implementasi KDMP, urutan roadmap, dan panduan testing

## 🛠️ Development

### Prerequisites

-   PHP 8.1+
-   Laravel 11
-   Laravel Sanctum
-   SQLite/MySQL

### Installation

```bash
composer install
php artisan migrate
php artisan serve
```

### Testing

```bash
php artisan test
```

### Code Structure

Project ini menggunakan **domain-based folder structure**. Lihat [Code Structure Documentation](./CODE_STRUCTURE.md) untuk detail lengkap tentang organisasi kode.

## 📞 Support

Untuk pertanyaan atau bantuan, silakan hubungi tim development.

---

**Last Updated:** October 2024  
**Version:** 1.0.0
