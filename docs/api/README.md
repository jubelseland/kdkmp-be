# 📚 API Documentation Index

Daftar lengkap dokumentasi API untuk sistem koperasi.

## 🚀 Quick Links

### 🔐 [Authentication API](./authentication.md)

Endpoint untuk autentikasi dan registrasi pengguna:

-   Login/Logout
-   Registrasi anggota
-   Verifikasi anggota
-   Data lokasi

### 🏦 [Savings API](./savings.md)

Endpoint untuk fitur simpanan:

-   Daftar rekening tabungan
-   Detail rekening
-   Total saldo
-   Setoran tabungan
-   Riwayat transaksi
-   Detail transaksi
-   Daftar tagihan wajib
-   Detail tagihan wajib
-   Bayar tagihan wajib (single & bulk)
-   Daftar permintaan penarikan
-   Detail permintaan penarikan
-   Buat permintaan penarikan
-   Batalkan permintaan penarikan

### 💳 [Payment Methods API](./payment-methods.md)

Endpoint untuk metode pembayaran:

-   Daftar metode pembayaran
-   Detail metode pembayaran
-   Support berbagai jenis pembayaran (`manual` / `automatic`)
-   Informasi akun pembayaran

### 🏧 [Payment Gateway / VA BTN](./payment-gateway.md)

Panduan integrasi FE untuk pembayaran otomatis Virtual Account:

-   Objek `payment` / `payment_instruction` (nomor VA, amount, expired)
-   Multi-VA (primary vs dynamic)
-   Polling status sesi gateway
-   Checklist tampilan nomor VA ke user

### 🏦 [Member Bank Accounts API](./member-bank-accounts.md)

Endpoint untuk mengelola rekening bank anggota:

-   Daftar rekening bank
-   Detail rekening bank
-   Tambah rekening bank
-   Update rekening bank
-   Hapus rekening bank

### 💰 [Loan Types API](./loan-types.md)

Endpoint untuk jenis pinjaman:

-   Daftar jenis pinjaman
-   Detail jenis pinjaman
-   Informasi bunga dan biaya
-   Dokumen yang diperlukan

### 📋 [Loan Applications API](./loan-applications.md)

Endpoint untuk pengajuan pinjaman:

-   Daftar pengajuan pinjaman
-   Detail pengajuan pinjaman
-   Buat pengajuan pinjaman
-   Update pengajuan pinjaman
-   Batalkan pengajuan pinjaman

### 📅 [Loan Schedules API](./loan-schedules.md)

Endpoint untuk jadwal angsuran pinjaman:

-   Daftar jadwal angsuran
-   Detail jadwal angsuran
-   Riwayat pembayaran per jadwal

### 💰 [Loan Payments API](./loan-payments.md)

Endpoint untuk pembayaran angsuran pinjaman:

-   Daftar pembayaran angsuran
-   Detail pembayaran angsuran
-   Buat pembayaran angsuran

### 💰 [SHU (Sisa Hasil Usaha) API](./shu.md)

Endpoint untuk melihat pendapatan SHU anggota:

-   Daftar distribusi SHU
-   Detail distribusi SHU
-   Ringkasan total SHU
-   Breakdown per status dan tahun

### 🛒 [Marketplace API](./marketplace.md)

API endpoints lengkap untuk marketplace cooperative yang menggabungkan fitur sembako (grocery) dan apotek (pharmacy):

**Store Management:**

-   Daftar toko dengan filter
-   Detail toko
-   Produk berdasarkan toko

**Product Management:**

-   Daftar produk dengan filter & sorting
-   Detail produk (by ID atau slug)
-   Filter by store, category, type, price range
-   Search produk

**Category Management:**

-   Daftar kategori dengan filter type & parent/children
-   Detail kategori (by ID atau slug)
-   Support hierarchical categories (parent-child)
-   Filter by grocery, pharmacy, general

**Cart Management:**

-   Get cart items (grouped by store)
-   Filter cart by product type (grocery, pharmacy, general)
-   Support multiple product types in one cart
-   Add item to cart
-   Update cart item quantity
-   Remove item from cart

**Checkout:**

-   Create order from cart
-   Support delivery & pickup
-   Prescription file upload for pharmacy products
-   Automatic stock reduction
-   Cart clearing after checkout

**Order Management:**

-   List orders with filters (status, date range, delivery type)
-   Get order detail (grouped by store)
-   Cancel order (with stock restoration)
-   Confirm delivery (mark as received)

### 📱 [Postman Setup](./postman-setup.md)

Panduan setup Postman untuk testing:

-   Environment variables
-   Collection structure
-   Test scripts
-   Mobile app integration tips

### 🎯 [Error Handling](./error-handling.md)

Panduan error handling:

-   HTTP status codes
-   Error response format
-   Common error scenarios
-   Mobile app error handling

---

## 📋 API Overview

### Base URL

```
http://127.0.0.1:8000/api
```

### Authentication

Semua API (kecuali login dan register) memerlukan Bearer Token:

```
Authorization: Bearer {access_token}
```

### Response Format

```json
{
    "success": true|false,
    "message": "Pesan response",
    "data": {
        // Response data
    },
    "errors": {
        // Validation errors (optional)
    }
}
```

---

## 🎯 API Endpoints Summary

### Authentication Endpoints

| Method | Endpoint                           | Description         | Auth Required |
| ------ | ---------------------------------- | ------------------- | ------------- |
| POST   | `/auth/login`                      | Login pengguna      | ❌            |
| POST   | `/auth/register`                   | Registrasi pengguna | ❌            |
| POST   | `/auth/logout`                     | Logout pengguna     | ✅            |
| GET    | `/auth/profile`                    | Profil pengguna     | ✅            |
| POST   | `/auth/verify-member`              | Verifikasi anggota  | ✅            |
| GET    | `/auth/member-verification-status` | Status verifikasi   | ✅            |

### Location Data Endpoints

| Method | Endpoint                     | Description            | Auth Required |
| ------ | ---------------------------- | ---------------------- | ------------- |
| GET    | `/auth/provinces`            | Daftar provinsi        | ❌            |
| GET    | `/auth/regencies`            | Daftar kabupaten/kota  | ❌            |
| GET    | `/auth/districts`            | Daftar kecamatan       | ❌            |
| GET    | `/auth/villages`             | Daftar kelurahan/desa  | ❌            |
| GET    | `/auth/cooperatives`         | Daftar koperasi        | ❌            |
| GET    | `/auth/cooperative-location` | Detail lokasi koperasi | ❌            |

### Savings Endpoints

| Method | Endpoint                     | Description              | Auth Required |
| ------ | ---------------------------- | ------------------------ | ------------- |
| GET    | `/savings/accounts`          | Daftar rekening tabungan | ✅            |
| GET    | `/savings/accounts/{id}`     | Detail rekening tabungan | ✅            |
| GET    | `/savings/total-balance`     | Total saldo              | ✅            |
| POST   | `/savings/deposit`           | Setoran tabungan         | ✅            |
| GET    | `/savings/transactions`      | Riwayat transaksi        | ✅            |
| GET    | `/savings/transactions/{id}` | Detail transaksi         | ✅            |
| GET    | `/savings/obligations`       | Daftar tagihan wajib     | ✅            |
| GET    | `/savings/obligations/{id}`  | Detail tagihan wajib     | ✅            |
| POST   | `/savings/obligations/pay`   | Bayar tagihan wajib      | ✅            |

### Payment Gateway Endpoints

| Method | Endpoint                                | Description                         | Auth Required |
| ------ | --------------------------------------- | ----------------------------------- | ------------- |
| GET    | `/payments/gateway/sessions/{session}`  | Polling status pembayaran VA        | ✅            |

> Callback bank (`POST /snap/v1/transfer-va/payment`) tidak dipanggil oleh FE. Detail: [payment-gateway.md](./payment-gateway.md).

---

## 🛠️ Development Workflow

### 1. Setup Environment

1. Install dependencies: `composer install`
2. Setup database: `php artisan migrate`
3. Start server: `php artisan serve`

### 2. Testing with Postman

1. Import collection dari [Postman Setup](./postman-setup.md)
2. Setup environment variables
3. Test authentication flow
4. Test savings endpoints

### 3. Mobile App Integration

1. Implement authentication flow
2. Handle token management
3. Implement error handling
4. Test with real data

---

## 📞 Support

Untuk pertanyaan atau bantuan:

-   Dokumentasi: Lihat file-file di folder ini
-   Issues: Buat issue di repository
-   Contact: Hubungi tim development

---

**Last Updated:** 16 Juli 2026  
**Version:** Unreleased (Payment Gateway VA)
