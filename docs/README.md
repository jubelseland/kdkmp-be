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

### 🏦 [Savings API](./api/savings/README.md)

-   Jenis simpanan, rekening, saldo
-   Transaksi & tagihan wajib
-   Setoran & pembayaran tagihan
-   Penarikan (ajukan / batalkan)

### 🎯 [Program Tabungan API](./api/program-tabungan/README.md)

-   Jenis & paket program
-   Rekening, dashboard, summary
-   Jadwal tagihan & deposit cicilan

### 🛒 [Marketplace API](./api/marketplace/README.md)

-   Toko, produk, kategori
-   Keranjang & multi-unit
-   Checkout, ongkir, batalkan, konfirmasi terima

### 💳 [Loan API](./api/loan/README.md)

-   Jenis pinjaman & estimasi
-   Pengajuan, ubah, batalkan
-   Jadwal angsuran & pembayaran

### 👤 [Member API](./api/member/README.md)

-   Alamat pengiriman & rekening bank
-   Pengajuan resign
-   SHU & notifikasi

### 📊 [Report API](./api/report/README.md)

-   Ringkasan koperasi & simpanan
-   Feed transaksi anggota
-   Unduh AD / ART

### 🛵 [Courier API](./api/courier/README.md)

-   Profil, ketersediaan, statistik
-   Pesanan & update status pengiriman
-   Wallet, penarikan, rekening bank, FCM

### 📰 [Article API](./api/article/README.md)

-   Daftar & detail artikel publik
-   Filter kategori / featured / search

### 📍 [Geocoding API](./api/geocoding/README.md)

-   Geocode & reverse geocode
-   Validasi koordinat

### 💳 [Payment API](./api/payment/README.md)

-   Metode pembayaran (`payment_mode`)
-   Polling sesi VA
-   Detail FE: [gateway.md](./api/payment/gateway.md)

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
