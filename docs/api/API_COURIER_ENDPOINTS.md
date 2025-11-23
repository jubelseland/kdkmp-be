# 📋 Daftar API Endpoints - Courier (Kurir)

**Tanggal Dibuat:** 2025-01-XX  
**Status:** Active

---

## 📌 Overview

Dokumentasi ini berisi daftar lengkap API endpoints untuk fitur Courier (Kurir) di aplikasi mobile. API ini memungkinkan kurir untuk mengelola profil, menerima orderan, update status pengiriman, mengelola wallet, dan mengelola rekening bank.

---

## 🔐 Authentication & Authorization

Semua endpoint memerlukan:

-   **Authentication:** `auth:sanctum`
-   **User Role:** User harus memiliki relasi `courier` (tidak ada middleware khusus, tetapi validasi dilakukan di controller)
-   **Rate Limiting:** Sesuai konfigurasi default Laravel

---

## 👤 1. Profile Management

### 1.1 Get Courier Profile

```
GET    /api/courier/profile
```

Mendapatkan informasi profil kurir termasuk data pribadi, ketersediaan, dan informasi wallet.

#### Response Example:

```json
{
    "success": true,
    "data": {
        "id": 1,
        "code": "KUR-001",
        "name": "John Courier",
        "phone": "081234567890",
        "vehicle_type": "motor",
        "vehicle_number": "B 1234 XYZ",
        "photo": "http://localhost:8000/storage/couriers/photo.jpg",
        "is_available": true,
        "total_deliveries": 150,
        "wallet": {
            "balance": 2500000.0,
            "total_earned": 5000000.0,
            "total_withdrawn": 2500000.0
        }
    }
}
```

#### Error Response (404):

```json
{
    "success": false,
    "message": "Data kurir tidak ditemukan"
}
```

---

## 🟢 2. Availability Management

### 2.1 Toggle Availability

```
PUT    /api/courier/toggle-availability
```

Mengubah status ketersediaan kurir secara toggle (online/offline). Jika saat ini `online`, akan menjadi `offline`, dan sebaliknya.

#### Response Example (Online):

```json
{
    "success": true,
    "message": "Anda sekarang online dan dapat menerima orderan",
    "data": {
        "is_available": true,
        "status": "online"
    }
}
```

#### Response Example (Offline):

```json
{
    "success": true,
    "message": "Anda sekarang offline dan tidak akan menerima orderan baru",
    "data": {
        "is_available": false,
        "status": "offline"
    }
}
```

### 2.2 Set Availability

```
PUT    /api/courier/set-availability
```

Mengatur status ketersediaan kurir secara eksplisit.

#### Request Body:

```json
{
    "is_available": true
}
```

#### Validasi:

-   `is_available`: Required, boolean (true/false)

#### Response Example:

```json
{
    "success": true,
    "message": "Anda sekarang online dan dapat menerima orderan",
    "data": {
        "is_available": true,
        "status": "online"
    }
}
```

#### Error Response (422):

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "is_available": ["The is available field is required."]
    }
}
```

---

## 📦 3. Order Management

### 3.1 List Orders

```
GET    /api/courier/orders
```

Mendapatkan daftar orderan yang di-assign ke kurir.

#### Query Parameters:

| Parameter  | Type   | Required | Description                                                     |
| ---------- | ------ | -------- | --------------------------------------------------------------- |
| `per_page` | int    | No       | Jumlah item per halaman (default: 15)                           |
| `status`   | string | No       | Filter by delivery tracking status (picked_up, on_the_way, dll) |

#### Example Request:

```
GET /api/courier/orders?per_page=10&status=on_the_way
```

#### Response Example:

```json
{
    "success": true,
    "data": [
        {
            "id": 1,
            "order_number": "ORD-20250127-0001",
            "tracking_number": "RESI123456789",
            "status": "on_delivery",
            "delivery_fee": 15000.0,
            "total_amount": 210000.0,
            "order_date": "2025-01-27",
            "member": {
                "name": "John Doe",
                "phone": "081234567890"
            },
            "delivery_address": {
                "recipient_name": "John Doe",
                "phone": "081234567890",
                "full_address": "Jl. Merdeka No. 123, RT 01/RW 02, Kelurahan Contoh, Kecamatan Contoh, Kota Contoh, 12345",
                "latitude": -6.2088,
                "longitude": 106.8456
            },
            "latest_tracking": {
                "status": "on_the_way",
                "notes": "Sedang dalam perjalanan",
                "updated_at": "2025-01-27 14:30:00"
            },
            "items_count": 3
        }
    ],
    "pagination": {
        "current_page": 1,
        "last_page": 2,
        "per_page": 15,
        "total": 20
    }
}
```

### 3.2 Get Order Detail

```
GET    /api/courier/orders/{id}
```

Mendapatkan detail lengkap orderan termasuk item, alamat pengiriman, dan tracking history.

#### Response Example:

```json
{
    "success": true,
    "data": {
        "id": 1,
        "order_number": "ORD-20250127-0001",
        "tracking_number": "RESI123456789",
        "status": "on_delivery",
        "delivery_fee": 15000.0,
        "total_amount": 210000.0,
        "order_date": "2025-01-27",
        "order_notes": "Tolong diantar pagi hari",
        "courier_notes": "Kurir akan mengambil paket pagi hari",
        "member": {
            "name": "John Doe",
            "phone": "081234567890"
        },
        "delivery_address": {
            "recipient_name": "John Doe",
            "phone": "081234567890",
            "full_address": "Jl. Merdeka No. 123, RT 01/RW 02, Kelurahan Contoh, Kecamatan Contoh, Kota Contoh, 12345",
            "latitude": -6.2088,
            "longitude": 106.8456,
            "notes": "Rumah warna hijau"
        },
        "items": [
            {
                "product_name": "Beras Premium 5kg",
                "quantity": 2,
                "price": 75000.0,
                "subtotal": 150000.0
            },
            {
                "product_name": "Minyak Goreng 2L",
                "quantity": 1,
                "price": 45000.0,
                "subtotal": 45000.0
            }
        ],
        "tracking_history": [
            {
                "id": 1,
                "status": "assigned",
                "notes": "Kurir telah ditugaskan",
                "latitude": null,
                "longitude": null,
                "photo": null,
                "created_at": "2025-01-27 10:00:00"
            },
            {
                "id": 2,
                "status": "picked_up",
                "notes": "Paket telah diambil",
                "latitude": -6.2088,
                "longitude": 106.8456,
                "photo": "http://localhost:8000/storage/delivery_tracking/pickup.jpg",
                "created_at": "2025-01-27 11:00:00"
            },
            {
                "id": 3,
                "status": "on_the_way",
                "notes": "Sedang dalam perjalanan",
                "latitude": -6.2088,
                "longitude": 106.8456,
                "photo": null,
                "created_at": "2025-01-27 14:30:00"
            }
        ]
    }
}
```

#### Error Response (404):

```json
{
    "success": false,
    "message": "Pesanan tidak ditemukan"
}
```

### 3.3 Update Delivery Status

```
POST   /api/courier/orders/{id}/update-status
```

Update status pengiriman orderan. Status yang dapat diupdate: `picked_up`, `on_the_way`, `arrived`, `delivered`.

#### Request Body (multipart/form-data):

| Parameter   | Type    | Required | Description                                                   |
| ----------- | ------- | -------- | ------------------------------------------------------------- |
| `status`    | string  | Yes      | Status pengiriman (picked_up, on_the_way, arrived, delivered) |
| `notes`     | string  | No       | Catatan tambahan (max: 500 karakter)                          |
| `latitude`  | numeric | No       | Latitude lokasi (range: -90 sampai 90)                        |
| `longitude` | numeric | No       | Longitude lokasi (range: -180 sampai 180)                     |
| `photo`     | file    | No       | Foto bukti (format: jpeg, png, jpg, max: 2MB)                 |

#### Validasi:

-   `status`: Required, harus salah satu dari: `picked_up`, `on_the_way`, `arrived`, `delivered`
-   `notes`: Optional, string, max 500 karakter
-   `latitude`: Optional, numeric, range -90 sampai 90
-   `longitude`: Optional, numeric, range -180 sampai 180
-   `photo`: Optional, image file, format: jpeg, png, jpg, max 2MB

#### Example Request:

```json
{
    "status": "picked_up",
    "notes": "Paket telah diambil dari gudang",
    "latitude": -6.2088,
    "longitude": 106.8456
}
```

#### Response Example:

```json
{
    "success": true,
    "message": "Status pengiriman berhasil diupdate",
    "data": {
        "tracking_id": 4,
        "status": "picked_up",
        "notes": "Paket telah diambil dari gudang",
        "photo": "http://localhost:8000/storage/delivery_tracking/photo.jpg",
        "created_at": "2025-01-27 15:00:00"
    }
}
```

#### Error Response (422):

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "status": ["The status field is required."],
        "latitude": ["The latitude must be between -90 and 90."]
    }
}
```

#### Error Response (404):

```json
{
    "success": false,
    "message": "Pesanan tidak ditemukan"
}
```

---

## 💰 4. Wallet Management

### 4.1 Get Wallet

```
GET    /api/courier/wallet
```

Mendapatkan informasi saldo wallet kurir.

#### Response Example:

```json
{
    "success": true,
    "data": {
        "balance": 2500000.0,
        "total_earned": 5000000.0,
        "total_withdrawn": 2500000.0
    }
}
```

### 4.2 Request Withdrawal

```
POST   /api/courier/wallet/withdraw
```

Membuat permintaan penarikan saldo wallet ke rekening bank.

#### Request Body:

```json
{
    "amount": 1000000.0,
    "courier_bank_id": 1,
    "notes": "Penarikan untuk kebutuhan pribadi"
}
```

#### Validasi:

-   `amount`: Required, numeric, minimum: 10000
-   `courier_bank_id`: Required, harus ada di tabel `courier_bank_accounts` dan milik kurir yang login
-   `notes`: Optional, string, max 500 karakter

#### Response Example (201 Created):

```json
{
    "success": true,
    "message": "Permintaan penarikan berhasil dibuat",
    "data": {
        "withdrawal_id": 1,
        "withdrawal_number": "WD-20250127-0001",
        "amount": 1000000.0,
        "status": "requested",
        "request_date": "2025-01-27"
    }
}
```

#### Error Response (400 - Saldo Tidak Cukup):

```json
{
    "success": false,
    "message": "Saldo tidak mencukupi",
    "data": {
        "current_balance": 500000.0,
        "requested_amount": 1000000.0
    }
}
```

#### Error Response (404 - Rekening Tidak Ditemukan):

```json
{
    "success": false,
    "message": "Rekening bank tidak ditemukan"
}
```

#### Error Response (422):

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "amount": ["The amount must be at least 10000."],
        "courier_bank_id": ["The selected courier bank id is invalid."]
    }
}
```

### 4.3 Get Withdrawal History

```
GET    /api/courier/wallet/withdrawals
```

Mendapatkan riwayat penarikan saldo.

#### Query Parameters:

| Parameter  | Type   | Required | Description                                                 |
| ---------- | ------ | -------- | ----------------------------------------------------------- |
| `per_page` | int    | No       | Jumlah item per halaman (default: 15)                       |
| `status`   | string | No       | Filter by status (requested, approved, rejected, disbursed) |

#### Example Request:

```
GET /api/courier/wallet/withdrawals?per_page=10&status=requested
```

#### Response Example:

```json
{
    "success": true,
    "data": [
        {
            "id": 1,
            "withdrawal_number": "WD-20250127-0001",
            "amount": 1000000.0,
            "status": "requested",
            "bank_account": {
                "bank_name": "Bank BCA",
                "account_number": "1234567890",
                "account_holder_name": "John Courier"
            },
            "request_date": "2025-01-27",
            "approval_date": null,
            "disbursement_date": null,
            "approval_notes": null,
            "bank_reference_number": null
        },
        {
            "id": 2,
            "withdrawal_number": "WD-20250126-0001",
            "amount": 500000.0,
            "status": "disbursed",
            "bank_account": {
                "bank_name": "Bank BCA",
                "account_number": "1234567890",
                "account_holder_name": "John Courier"
            },
            "request_date": "2025-01-26",
            "approval_date": "2025-01-26",
            "disbursement_date": "2025-01-27",
            "approval_notes": "Disetujui oleh admin",
            "bank_reference_number": "TRF123456789"
        }
    ],
    "pagination": {
        "current_page": 1,
        "last_page": 1,
        "per_page": 15,
        "total": 2
    }
}
```

---

## 🏦 5. Bank Account Management

### 5.1 List Bank Accounts

```
GET    /api/courier/bank-accounts
```

Mendapatkan daftar rekening bank kurir. Rekening utama (primary) akan muncul di urutan pertama.

#### Response Example:

```json
{
    "success": true,
    "data": [
        {
            "id": 1,
            "bank_name": "Bank BCA",
            "account_number": "1234567890",
            "account_holder_name": "John Courier",
            "is_primary": true,
            "created_at": "2025-01-15 10:00:00"
        },
        {
            "id": 2,
            "bank_name": "Bank Mandiri",
            "account_number": "0987654321",
            "account_holder_name": "John Courier",
            "is_primary": false,
            "created_at": "2025-01-20 14:30:00"
        }
    ]
}
```

### 5.2 Add Bank Account

```
POST   /api/courier/bank-accounts
```

Menambahkan rekening bank baru. Jika ini adalah rekening pertama, otomatis menjadi primary.

#### Request Body:

```json
{
    "bank_name": "Bank BCA",
    "account_number": "1234567890",
    "account_holder_name": "John Courier",
    "is_primary": false
}
```

#### Validasi:

-   `bank_name`: Required, string, max 100 karakter
-   `account_number`: Required, string, max 50 karakter
-   `account_holder_name`: Required, string, max 255 karakter
-   `is_primary`: Optional, boolean (default: false). Jika true, rekening lain akan di-unset sebagai primary

#### Response Example (201 Created):

```json
{
    "success": true,
    "message": "Rekening bank berhasil ditambahkan",
    "data": {
        "id": 3,
        "bank_name": "Bank BCA",
        "account_number": "1234567890",
        "account_holder_name": "John Courier",
        "is_primary": false
    }
}
```

#### Error Response (422):

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "bank_name": ["The bank name field is required."],
        "account_number": ["The account number field is required."]
    }
}
```

### 5.3 Set Primary Bank Account

```
PUT    /api/courier/bank-accounts/{id}/set-primary
```

Mengatur rekening bank sebagai rekening utama. Rekening lain akan otomatis di-unset sebagai primary.

#### Response Example:

```json
{
    "success": true,
    "message": "Rekening bank berhasil diatur sebagai utama"
}
```

#### Error Response (404):

```json
{
    "success": false,
    "message": "Rekening bank tidak ditemukan"
}
```

### 5.4 Delete Bank Account

```
DELETE /api/courier/bank-accounts/{id}
```

Menghapus rekening bank. Rekening yang sudah digunakan untuk penarikan tidak dapat dihapus.

#### Response Example:

```json
{
    "success": true,
    "message": "Rekening bank berhasil dihapus"
}
```

#### Error Response (404):

```json
{
    "success": false,
    "message": "Rekening bank tidak ditemukan"
}
```

#### Error Response (400 - Rekening Sudah Digunakan):

```json
{
    "success": false,
    "message": "Rekening bank tidak dapat dihapus karena sudah digunakan untuk penarikan"
}
```

**Catatan:** Jika rekening yang dihapus adalah primary, rekening lain (jika ada) akan otomatis di-set sebagai primary.

---

## 📝 Summary Endpoints

### Endpoints by Category:

**Profile:**

-   `GET /api/courier/profile`

**Availability:**

-   `PUT /api/courier/toggle-availability`
-   `PUT /api/courier/set-availability`

**Orders:**

-   `GET /api/courier/orders`
-   `GET /api/courier/orders/{id}`
-   `POST /api/courier/orders/{id}/update-status`

**Wallet:**

-   `GET /api/courier/wallet`
-   `POST /api/courier/wallet/withdraw`
-   `GET /api/courier/wallet/withdrawals`

**Bank Accounts:**

-   `GET /api/courier/bank-accounts`
-   `POST /api/courier/bank-accounts`
-   `PUT /api/courier/bank-accounts/{id}/set-primary`
-   `DELETE /api/courier/bank-accounts/{id}`

**Total: 13 endpoints**

---

## 🔒 Security & Validation

### Business Rules:

1. **Profile:**

    - User harus memiliki relasi `courier`
    - Wallet akan otomatis dibuat jika belum ada saat mengambil profil

2. **Availability:**

    - Status `is_available` menentukan apakah kurir dapat menerima orderan baru
    - Admin dapat mengassign order ke kurir yang `is_available = true`

3. **Orders:**

    - Kurir hanya dapat melihat order yang di-assign ke dirinya (`courier_id`)
    - Status tracking yang valid: `picked_up`, `on_the_way`, `arrived`, `delivered`
    - Foto bukti disimpan di `storage/app/public/delivery_tracking/`

4. **Withdrawal:**

    - Minimum penarikan: Rp 10.000
    - Saldo harus mencukupi
    - Rekening bank harus milik kurir yang login
    - Status withdrawal: `requested` → `approved` → `disbursed` (atau `rejected`)

5. **Bank Account:**
    - Rekening pertama otomatis menjadi primary
    - Hanya satu rekening yang bisa menjadi primary
    - Rekening yang sudah digunakan untuk withdrawal tidak dapat dihapus

---

## 📦 Response Format

Semua response mengikuti format:

```json
{
    "success": true|false,
    "message": "Message description",
    "data": { ... },
    "pagination": {  // untuk list endpoints
        "current_page": 1,
        "last_page": 1,
        "per_page": 15,
        "total": 1
    },
    "errors": {  // untuk validation errors
        "field": ["Error message"]
    }
}
```

---

## 📊 Delivery Tracking Status

Status yang dapat digunakan untuk update delivery status:

| Status       | Deskripsi                               |
| ------------ | --------------------------------------- |
| `picked_up`  | Paket telah diambil dari gudang/toko    |
| `on_the_way` | Kurir sedang dalam perjalanan ke tujuan |
| `arrived`    | Kurir telah sampai di lokasi tujuan     |
| `delivered`  | Paket telah diterima oleh penerima      |

**Catatan:** Status `delivered` biasanya di-set oleh member melalui API order confirmation, tetapi kurir juga dapat mengupdate status ini.

---

## 💡 Tips & Best Practices

1. **Photo Upload:**

    - Disarankan mengupload foto untuk status `picked_up` dan `delivered` sebagai bukti
    - Format foto: JPEG, PNG, JPG
    - Maksimal ukuran: 2MB

2. **Location Tracking:**

    - Disarankan mengirim `latitude` dan `longitude` untuk setiap update status
    - Membantu tracking real-time lokasi kurir

3. **Withdrawal:**

    - Pastikan rekening bank sudah terverifikasi sebelum melakukan penarikan
    - Proses approval dilakukan oleh admin, jadi tidak instan

4. **Availability:**
    - Set `is_available = false` saat istirahat atau tidak dapat menerima orderan
    - Set `is_available = true` saat siap menerima orderan baru

---

**Last Updated:** 2025-01-XX  
**Version:** 1.0.0
