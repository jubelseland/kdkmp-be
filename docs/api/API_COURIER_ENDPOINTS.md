# 📋 Daftar API Endpoints - Courier (Kurir)

**Tanggal Dibuat:** 2025-01-XX  
**Status:** Active

---

## 📌 Ringkasan

Dokumentasi ini berisi daftar lengkap API endpoints untuk fitur Courier (Kurir) di aplikasi mobile. API ini memungkinkan kurir untuk mengelola profil, menerima orderan, update status pengiriman, mengelola wallet, dan mengelola rekening bank.

---

## 🔐 Autentikasi & Otorisasi

Semua endpoint memerlukan:

-   **Authentication:** `auth:sanctum`
-   **User Role:** User harus memiliki relasi `courier` (tidak ada middleware khusus, tetapi validasi dilakukan di controller)
-   **Rate Limiting:** Sesuai konfigurasi default Laravel

---

## 👤 1. Manajemen Profil

### 1.1 Dapatkan Profil Kurir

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
            "available_balance": 2300000.0,
            "pending_withdrawals": 200000.0,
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

## 📊 2. Dashboard Statistik

### 2.1 Dapatkan Statistik Kurir

```
GET    /api/courier/statistics
```

Mendapatkan statistik lengkap kurir untuk dashboard, termasuk total order, earnings, dan wallet information.

#### Response Example:

```json
{
    "success": true,
    "message": "Statistik berhasil diambil",
    "data": {
        "total_deliveries": 150,
        "total_orders": 200,
        "completed_orders": 150,
        "delivered_orders": 10,
        "on_delivery_orders": 5,
        "wallet": {
            "balance": 2500000.0,
            "available_balance": 2300000.0,
            "pending_withdrawals": 200000.0,
            "total_earned": 5000000.0,
            "total_withdrawn": 2500000.0,
            "earned_this_month": 750000.0,
            "earned_this_week": 250000.0
        },
        "withdrawals": {
            "total": 50,
            "pending": 2,
            "pending_amount": 200000.0
        },
        "recent_activity": {
            "deliveries_last_7_days": 15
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

## 🟢 3. Manajemen Ketersediaan

### 3.1 Toggle Ketersediaan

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

---

## 📦 4. Manajemen Pesanan

### 4.1 Daftar Pesanan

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

### 4.2 Dapatkan Detail Pesanan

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

### 4.3 Update Status Pengiriman

```
POST   /api/courier/orders/{id}/update-status
```

Update status pengiriman orderan. Status yang dapat diupdate: `picked_up`, `on_the_way`, `arrived`, `delivered`.

**Penting:** Status harus mengikuti urutan yang benar dan tidak bisa di-skip:

-   `assigned` → `picked_up` → `on_the_way` → `arrived` → `delivered`

#### Request Body (multipart/form-data):

| Parameter   | Type    | Required    | Description                                                                                      |
| ----------- | ------- | ----------- | ------------------------------------------------------------------------------------------------ |
| `status`    | string  | Yes         | Status pengiriman (picked_up, on_the_way, arrived, delivered)                                    |
| `latitude`  | numeric | No          | Latitude lokasi (range: -90 sampai 90)                                                           |
| `longitude` | numeric | No          | Longitude lokasi (range: -180 sampai 180)                                                        |
| `photo`     | file    | Conditional | Foto bukti (format: jpeg, png, jpg, max: 2MB) **WAJIB** untuk status `picked_up` dan `delivered` |

**Catatan:** Field `notes` tidak diperlukan dalam request karena akan otomatis di-generate berdasarkan status yang dipilih.

#### Validasi:

-   `status`: Required, harus salah satu dari: `picked_up`, `on_the_way`, `arrived`, `delivered`
-   `status`: Harus mengikuti urutan status yang valid (tidak bisa skip status)
-   `latitude`: Optional, numeric, range -90 sampai 90
-   `longitude`: Optional, numeric, range -180 sampai 180
-   `photo`: **Wajib** untuk status `picked_up` dan `delivered`, image file, format: jpeg, png, jpg, max 2MB

**Catatan:**

-   Field `notes` akan otomatis di-generate berdasarkan status:
    -   `picked_up`: "Paket telah diambil dari toko"
    -   `on_the_way`: "Kurir sedang dalam perjalanan menuju lokasi tujuan"
    -   `arrived`: "Kurir telah sampai di lokasi tujuan"
    -   `delivered`: "Paket telah diterima oleh penerima"

#### Status Sequence Validation:

-   Jika status terakhir adalah `assigned` (atau belum ada tracking), status berikutnya yang valid adalah `picked_up`
-   Jika status terakhir adalah `picked_up`, status berikutnya yang valid adalah `on_the_way`
-   Jika status terakhir adalah `on_the_way`, status berikutnya yang valid adalah `arrived`
-   Jika status terakhir adalah `arrived`, status berikutnya yang valid adalah `delivered`
-   Tidak dapat skip status (misalnya langsung dari `assigned` ke `delivered`)

#### Example Request:

```json
{
    "status": "picked_up",
    "latitude": -6.2088,
    "longitude": 106.8456
}
```

**Catatan:** `notes` tidak perlu dikirim, akan otomatis di-generate berdasarkan status.

#### Response Example (Status: picked_up):

```json
{
    "success": true,
    "message": "Status berhasil diupdate: Paket telah diambil dari toko",
    "data": {
        "tracking_id": 4,
        "status": "picked_up",
        "notes": "Paket telah diambil dari toko",
        "latitude": -6.2088,
        "longitude": 106.8456,
        "photo": "http://localhost:8000/storage/delivery_tracking/photo.jpg",
        "created_at": "2025-01-27 15:00:00"
    }
}
```

**Catatan:** Pesan response berbeda tergantung status yang diupdate:

-   `picked_up`: "Status berhasil diupdate: Paket telah diambil dari toko"
-   `on_the_way`: "Status berhasil diupdate: Sedang dalam perjalanan"
-   `arrived`: "Status berhasil diupdate: Sudah sampai di lokasi tujuan"
-   `delivered`: "Status berhasil diupdate: Paket telah diterima"

Ketika status diupdate ke `delivered`, status order akan otomatis diubah menjadi `delivered` juga.

#### Error Response (422 - Status Sequence Invalid):

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "status": [
            "Status tidak dapat diubah dari \"Ditugaskan\" ke \"Terkirim\". Status berikutnya yang valid: \"Paket Diambil\""
        ]
    }
}
```

#### Error Response (422 - Photo Required):

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "photo": [
            "Foto bukti pengambilan paket wajib diupload untuk status \"picked_up\""
        ]
    }
}
```

#### Error Response (422 - General Validation):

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

## 💰 5. Manajemen Wallet

### 5.1 Dapatkan Wallet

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
        "available_balance": 2300000.0,
        "pending_withdrawals": 200000.0,
        "total_earned": 5000000.0,
        "total_withdrawn": 2500000.0
    }
}
```

**Catatan:**

-   `balance`: Saldo total wallet saat ini
-   `available_balance`: Saldo yang tersedia untuk withdrawal (balance - pending withdrawals)
-   `pending_withdrawals`: Total amount dari withdrawal yang masih pending (requested/approved)

### 5.2 Dapatkan Riwayat Transaksi Wallet

```
GET    /api/courier/wallet/transactions
```

Mendapatkan riwayat transaksi wallet (credit dan debit) dengan detail lengkap.

#### Query Parameters:

| Parameter        | Type   | Required | Description                                            |
| ---------------- | ------ | -------- | ------------------------------------------------------ |
| `per_page`       | int    | No       | Jumlah item per halaman (default: 15)                  |
| `type`           | string | No       | Filter by type (credit/debit)                          |
| `reference_type` | string | No       | Filter by reference type (order/withdrawal/adjustment) |
| `start_date`     | date   | No       | Filter transaksi dari tanggal (format: YYYY-MM-DD)     |
| `end_date`       | date   | No       | Filter transaksi sampai tanggal (format: YYYY-MM-DD)   |

#### Example Request:

```
GET /api/courier/wallet/transactions?type=credit&start_date=2025-01-01&end_date=2025-01-31
```

#### Response Example:

```json
{
    "success": true,
    "message": "Riwayat transaksi wallet berhasil diambil",
    "data": [
        {
            "id": 1,
            "type": "credit",
            "amount": 15000.0,
            "balance_before": 2485000.0,
            "balance_after": 2500000.0,
            "reference_type": "order",
            "reference_id": 123,
            "description": "Pendapatan ongkir",
            "order": {
                "order_number": "ORD-20250127-0001",
                "delivery_fee": 15000.0
            },
            "created_at": "2025-01-27 15:30:00"
        },
        {
            "id": 2,
            "type": "debit",
            "amount": 1000000.0,
            "balance_before": 3500000.0,
            "balance_after": 2500000.0,
            "reference_type": "withdrawal",
            "reference_id": 45,
            "description": "Penarikan dana",
            "withdrawal": {
                "withdrawal_number": "WD-20250127-0001",
                "amount": 1000000.0,
                "status": "disbursed"
            },
            "created_at": "2025-01-26 10:00:00"
        }
    ],
    "pagination": {
        "current_page": 1,
        "last_page": 5,
        "per_page": 15,
        "total": 75
    }
}
```

**Catatan:**

-   Field `order` hanya muncul jika `reference_type` adalah `order`
-   Field `withdrawal` hanya muncul jika `reference_type` adalah `withdrawal`

### 5.3 Request Penarikan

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

#### Error Response (400 - Saldo Tersedia Tidak Cukup):

```json
{
    "success": false,
    "message": "Saldo tersedia tidak mencukupi",
    "data": {
        "current_balance": 500000.0,
        "pending_withdrawals": 300000.0,
        "available_balance": 200000.0,
        "requested_amount": 500000.0
    }
}
```

**Catatan:** Validasi withdrawal menggunakan `available_balance` (balance - pending withdrawals), bukan `current_balance`. Ini mencegah kurir melakukan withdrawal melebihi saldo yang tersedia saat ada withdrawal yang masih pending.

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

### 5.4 Dapatkan Riwayat Penarikan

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

## 🏦 6. Manajemen Rekening Bank

### 6.1 Daftar Rekening Bank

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

### 6.2 Tambah Rekening Bank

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

### 6.3 Update Rekening Bank

```
PUT    /api/courier/bank-accounts/{id}
```

Memperbarui data rekening bank yang sudah ada. Semua field bersifat optional (partial update).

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

-   `bank_name`: Optional, string, max 100 karakter (jika diisi, wajib diisi)
-   `account_number`: Optional, string, max 50 karakter (jika diisi, wajib diisi)
-   `account_holder_name`: Optional, string, max 255 karakter (jika diisi, wajib diisi)
-   `is_primary`: Optional, boolean. Jika true, rekening lain akan di-unset sebagai primary

#### Response Example:

```json
{
    "success": true,
    "message": "Rekening bank berhasil diperbarui",
    "data": {
        "id": 3,
        "bank_name": "Bank BCA",
        "account_number": "1234567890",
        "account_holder_name": "John Courier",
        "is_primary": false,
        "created_at": "2025-01-15 10:00:00",
        "updated_at": "2025-01-27 14:30:00"
    }
}
```

#### Error Response (404):

```json
{
    "success": false,
    "message": "Rekening bank tidak ditemukan"
}
```

#### Error Response (400 - Nomor Rekening Tidak Bisa Diubah):

```json
{
    "success": false,
    "message": "Nomor rekening tidak dapat diubah karena rekening sudah digunakan untuk penarikan"
}
```

**Catatan:** Jika rekening sudah digunakan untuk withdrawal, nomor rekening tidak dapat diubah. Field lain (bank_name, account_holder_name) masih bisa diubah.

#### Error Response (422 - Rekening Duplikat):

```json
{
    "success": false,
    "message": "Rekening bank dengan nomor tersebut sudah terdaftar"
}
```

**Catatan:** Tidak boleh ada duplikasi kombinasi `bank_name` + `account_number` untuk kurir yang sama.

#### Error Response (422 - Validasi):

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

### 6.4 Atur Rekening Bank Utama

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

### 6.5 Hapus Rekening Bank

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

## 📝 Ringkasan Endpoints

### Endpoints Berdasarkan Kategori:

**Profil:**

-   `GET /api/courier/profile`

**Statistik:**

-   `GET /api/courier/statistics`

**Ketersediaan:**

-   `PUT /api/courier/toggle-availability`

**Pesanan:**

-   `GET /api/courier/orders`
-   `GET /api/courier/orders/{id}`
-   `POST /api/courier/orders/{id}/update-status`

**Wallet:**

-   `GET /api/courier/wallet`
-   `GET /api/courier/wallet/transactions`
-   `POST /api/courier/wallet/withdraw`
-   `GET /api/courier/wallet/withdrawals`

**Rekening Bank:**

-   `GET /api/courier/bank-accounts`
-   `POST /api/courier/bank-accounts`
-   `PUT /api/courier/bank-accounts/{id}`
-   `PUT /api/courier/bank-accounts/{id}/set-primary`
-   `DELETE /api/courier/bank-accounts/{id}`

**Total: 15 endpoints**

---

## 🔒 Keamanan & Validasi

### Aturan Bisnis:

1. **Profil:**

    - User harus memiliki relasi `courier`
    - Wallet akan otomatis dibuat jika belum ada saat mengambil profil

2. **Ketersediaan:**

    - Status `is_available` menentukan apakah kurir dapat menerima orderan baru
    - Admin dapat mengassign order ke kurir yang `is_available = true`

3. **Pesanan:**

    - Kurir hanya dapat melihat order yang di-assign ke dirinya (`courier_id`)
    - Status tracking yang valid: `picked_up`, `on_the_way`, `arrived`, `delivered`
    - Status harus mengikuti urutan yang benar (tidak bisa skip status)
    - Field `notes` akan otomatis di-generate berdasarkan status (tidak perlu dikirim dalam request)
    - Foto bukti **wajib** untuk status `picked_up` dan `delivered`
    - Foto bukti disimpan di `storage/app/public/delivery_tracking/`
    - Ketika status tracking diupdate ke `delivered`, status order otomatis menjadi `delivered`

4. **Penarikan:**

    - Minimum penarikan: Rp 10.000
    - Validasi menggunakan `available_balance` (balance - pending withdrawals), bukan `current_balance`
    - Ini mencegah kurir melakukan withdrawal melebihi saldo yang tersedia saat ada withdrawal yang masih pending
    - Rekening bank harus milik kurir yang login
    - Status withdrawal: `requested` → `approved` → `disbursed` (atau `rejected`)

5. **Rekening Bank:**

    - Rekening pertama otomatis menjadi primary
    - Hanya satu rekening yang bisa menjadi primary
    - Rekening yang sudah digunakan untuk withdrawal tidak dapat dihapus
    - Nomor rekening yang sudah digunakan untuk withdrawal tidak dapat diubah (field lain masih bisa diubah)
    - Tidak boleh ada duplikasi kombinasi `bank_name` + `account_number` untuk kurir yang sama

6. **Statistik:**
    - Menampilkan statistik lengkap untuk dashboard kurir
    - Termasuk total orders, earnings (per bulan/minggu), wallet info, dan recent activity

---

## 📦 Format Response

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

## 📊 Status Tracking Pengiriman

Status yang dapat digunakan untuk update delivery status:

| Status       | Deskripsi                                     | Urutan | Foto Wajib |
| ------------ | --------------------------------------------- | ------ | ---------- |
| `assigned`   | Kurir telah ditugaskan (auto-set saat assign) | 1      | Tidak      |
| `picked_up`  | Paket telah diambil dari gudang/toko          | 2      | **Ya**     |
| `on_the_way` | Kurir sedang dalam perjalanan ke tujuan       | 3      | Tidak      |
| `arrived`    | Kurir telah sampai di lokasi tujuan           | 4      | Tidak      |
| `delivered`  | Paket telah diterima oleh penerima            | 5      | **Ya**     |

**Urutan Status (Tidak Bisa Di-skip):**

```
assigned → picked_up → on_the_way → arrived → delivered
```

**Catatan:**

-   Status harus mengikuti urutan di atas dan tidak bisa di-skip
-   Status `assigned` otomatis dibuat saat admin assign courier ke order
-   Foto bukti **wajib** untuk status `picked_up` dan `delivered`
-   Ketika status diupdate ke `delivered`, status order otomatis menjadi `delivered` juga

---

## 💡 Tips & Praktik Terbaik

1. **Photo Upload:**

    - **Wajib** mengupload foto untuk status `picked_up` (bukti pengambilan paket) dan `delivered` (bukti pengiriman)
    - Format foto: JPEG, PNG, JPG
    - Maksimal ukuran: 2MB
    - Request akan ditolak jika foto tidak diupload untuk status yang mewajibkan foto

2. **Status Sequence:**

    - Status harus mengikuti urutan yang benar: `assigned` → `picked_up` → `on_the_way` → `arrived` → `delivered`
    - Tidak bisa skip status (misalnya langsung dari `assigned` ke `delivered`)
    - Request akan ditolak jika status tidak valid sesuai urutan

3. **Location Tracking:**

    - Disarankan mengirim `latitude` dan `longitude` untuk setiap update status
    - Membantu tracking real-time lokasi kurir
    - Tidak wajib, tapi sangat disarankan untuk akurasi tracking

4. **Withdrawal:**

    - Validasi withdrawal menggunakan `available_balance` (balance - pending withdrawals)
    - Pastikan `available_balance` cukup sebelum request withdrawal
    - Pastikan rekening bank sudah terverifikasi sebelum melakukan penarikan
    - Proses approval dilakukan oleh admin, jadi tidak instan
    - Selama withdrawal masih pending (requested/approved), amount tersebut akan mengurangi `available_balance`

5. **Availability:**
    - Set `is_available = false` saat istirahat atau tidak dapat menerima orderan
    - Set `is_available = true` saat siap menerima orderan baru

---

**Last Updated:** 2025-01-27  
**Version:** 1.2.1

**Changelog:**

-   **v1.2.1 (2025-01-27):**

    -   ❌ Removed `PUT /api/courier/set-availability` endpoint (using toggle only)

-   **v1.2.0 (2025-01-27):**

    -   ✅ Added `PUT /api/courier/bank-accounts/{id}` endpoint for updating bank account
    -   ✅ Added validation to prevent duplicate bank account (same bank_name + account_number)
    -   ✅ Added protection: account_number cannot be changed if bank account is used in withdrawal

-   **v1.1.0 (2025-01-27):**
    -   ✅ Added `GET /api/courier/statistics` endpoint for dashboard statistics
    -   ✅ Added `GET /api/courier/wallet/transactions` endpoint for wallet transaction history
    -   ✅ Updated wallet response to include `available_balance` and `pending_withdrawals`
    -   ✅ Updated withdrawal validation to use `available_balance` instead of `current_balance`
    -   ✅ Added status sequence validation for delivery tracking (cannot skip status)
    -   ✅ Made photo mandatory for `picked_up` and `delivered` status
    -   ✅ Auto-update order status to `delivered` when tracking status becomes `delivered`
