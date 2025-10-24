# 🏦 Savings API

Dokumentasi lengkap untuk endpoint fitur simpanan anggota.

## 📋 Daftar Endpoint

-   [Daftar Rekening Tabungan](#1-daftar-rekening-tabungan)
-   [Detail Rekening Tabungan](#2-detail-rekening-tabungan)
-   [Total Saldo](#3-total-saldo)
-   [Setoran Tabungan](#4-setoran-tabungan)
-   [Riwayat Transaksi](#5-riwayat-transaksi)
-   [Detail Transaksi](#6-detail-transaksi)

---

## 1. Daftar Rekening Tabungan

**GET** `/api/savings/accounts`

Mendapatkan daftar semua rekening tabungan anggota.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: application/json
```

### Response (200)

```json
{
    "success": true,
    "message": "Daftar rekening tabungan berhasil diambil",
    "data": {
        "accounts": [
            {
                "id": 1,
                "account_number": "TAB-001-2024",
                "balance": "1.500.000,00",
                "balance_raw": 1500000.0,
                "total_deposits": "2.000.000,00",
                "total_deposits_raw": 2000000.0,
                "total_withdrawals": "500.000,00",
                "total_withdrawals_raw": 500000.0,
                "saving_type": {
                    "id": 1,
                    "name": "Tabungan Pokok",
                    "code": "POKOK",
                    "minimum_amount": "100.000,00",
                    "minimum_amount_raw": 100000.0,
                    "is_mandatory": true,
                    "is_withdrawable": false,
                    "description": "Tabungan pokok anggota koperasi"
                },
                "cooperative": {
                    "id": 1,
                    "name": "Koperasi Karyawan PT ABC",
                    "legal_number": "123456789"
                },
                "created_at": "2024-01-01T00:00:00.000000Z",
                "updated_at": "2024-01-15T10:30:00.000000Z"
            }
        ],
        "total_accounts": 3,
        "total_balance": "5.250.000,00",
        "total_balance_raw": 5250000.0
    }
}
```

---

## 2. Detail Rekening Tabungan

**GET** `/api/savings/accounts/{account_id}`

Mendapatkan detail rekening tabungan tertentu beserta 10 transaksi terbaru.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: application/json
```

### Response (200)

```json
{
    "success": true,
    "message": "Detail rekening tabungan berhasil diambil",
    "data": {
        "id": 1,
        "account_number": "TAB-001-2024",
        "balance": "1.500.000,00",
        "balance_raw": 1500000.0,
        "total_deposits": "2.000.000,00",
        "total_deposits_raw": 2000000.0,
        "total_withdrawals": "500.000,00",
        "total_withdrawals_raw": 500000.0,
        "saving_type": {
            "id": 1,
            "name": "Tabungan Pokok",
            "code": "POKOK",
            "minimum_amount": "100.000,00",
            "minimum_amount_raw": 100000.0,
            "is_mandatory": true,
            "is_withdrawable": false,
            "description": "Tabungan pokok anggota koperasi"
        },
        "cooperative": {
            "id": 1,
            "name": "Koperasi Karyawan PT ABC",
            "legal_number": "123456789",
            "address": "Jl. Contoh No. 123",
            "phone": "021-12345678",
            "email": "info@koperasi.com"
        },
        "recent_transactions": [
            {
                "id": 1,
                "reference_number": "TXN-001-2024",
                "transaction_type": "pokok",
                "amount": "500.000,00",
                "amount_raw": 500000.0,
                "balance_after": "1.500.000,00",
                "balance_after_raw": 1500000.0,
                "confirmation_status": "confirmed",
                "description": "Setoran tabungan pokok",
                "transaction_date": "2024-01-15",
                "created_at": "2024-01-15T10:30:00.000000Z"
            }
        ],
        "created_at": "2024-01-01T00:00:00.000000Z",
        "updated_at": "2024-01-15T10:30:00.000000Z"
    }
}
```

---

## 3. Total Saldo

**GET** `/api/savings/total-balance`

Mendapatkan total saldo dari semua rekening tabungan dengan breakdown per jenis tabungan.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: application/json
```

### Response (200)

```json
{
    "success": true,
    "message": "Total saldo berhasil diambil",
    "data": {
        "total_balance": "5.250.000,00",
        "total_balance_raw": 5250000.0,
        "total_deposits": "6.000.000,00",
        "total_deposits_raw": 6000000.0,
        "total_withdrawals": "750.000,00",
        "total_withdrawals_raw": 750000.0,
        "total_accounts": 3,
        "balance_by_type": [
            {
                "saving_type": {
                    "id": 1,
                    "name": "Tabungan Pokok",
                    "code": "POKOK"
                },
                "balance": "1.500.000,00",
                "balance_raw": 1500000.0,
                "account_count": 1
            },
            {
                "saving_type": {
                    "id": 2,
                    "name": "Tabungan Wajib",
                    "code": "WAJIB"
                },
                "balance": "2.000.000,00",
                "balance_raw": 2000000.0,
                "account_count": 1
            },
            {
                "saving_type": {
                    "id": 3,
                    "name": "Tabungan Sukarela",
                    "code": "SUKARELA"
                },
                "balance": "1.750.000,00",
                "balance_raw": 1750000.0,
                "account_count": 1
            }
        ],
        "member": {
            "id": 1,
            "member_number": "KOPKSB-0001",
            "full_name": "John Doe"
        },
        "cooperative": {
            "id": 1,
            "name": "Koperasi Karyawan PT ABC"
        }
    }
}
```

---

## 📊 Data Structure

### Saving Account Object

| Field                   | Type    | Description                 |
| ----------------------- | ------- | --------------------------- |
| `id`                    | integer | ID rekening tabungan        |
| `account_number`        | string  | Nomor rekening tabungan     |
| `balance`               | string  | Saldo saat ini (formatted)  |
| `balance_raw`           | float   | Saldo saat ini (raw)        |
| `total_deposits`        | string  | Total setoran (formatted)   |
| `total_deposits_raw`    | float   | Total setoran (raw)         |
| `total_withdrawals`     | string  | Total penarikan (formatted) |
| `total_withdrawals_raw` | float   | Total penarikan (raw)       |

### Saving Type Object

| Field                | Type    | Description                |
| -------------------- | ------- | -------------------------- |
| `id`                 | integer | ID jenis tabungan          |
| `name`               | string  | Nama jenis tabungan        |
| `code`               | string  | Kode jenis tabungan        |
| `minimum_amount`     | string  | Jumlah minimum (formatted) |
| `minimum_amount_raw` | float   | Jumlah minimum (raw)       |
| `is_mandatory`       | boolean | Apakah wajib               |
| `is_withdrawable`    | boolean | Apakah bisa ditarik        |
| `description`        | string  | Deskripsi jenis tabungan   |

### Transaction Object

| Field                 | Type    | Description                                      |
| --------------------- | ------- | ------------------------------------------------ |
| `id`                  | integer | ID transaksi                                     |
| `reference_number`    | string  | Nomor referensi transaksi                        |
| `transaction_type`    | string  | Jenis transaksi (pokok/wajib/sukarela/penarikan) |
| `amount`              | string  | Jumlah transaksi (formatted)                     |
| `amount_raw`          | float   | Jumlah transaksi (raw)                           |
| `balance_after`       | string  | Saldo setelah transaksi (formatted)              |
| `balance_after_raw`   | float   | Saldo setelah transaksi (raw)                    |
| `confirmation_status` | string  | Status konfirmasi (pending/confirmed/rejected)   |
| `description`         | string  | Deskripsi transaksi                              |
| `transaction_date`    | date    | Tanggal transaksi                                |

---

## 🎯 Jenis Tabungan

### 1. Tabungan Pokok

-   **Wajib** untuk semua anggota
-   **Tidak bisa ditarik** (locked)
-   Minimum amount sesuai aturan koperasi

### 2. Tabungan Wajib

-   **Wajib** dibayar setiap bulan
-   **Bisa ditarik** dengan syarat tertentu
-   Auto-generate setiap bulan

### 3. Tabungan Sukarela

-   **Opsional** untuk anggota
-   **Bisa ditarik** kapan saja
-   Minimum amount sesuai aturan koperasi

---

---

## 4. Setoran Tabungan

**POST** `/api/savings/deposit`

Melakukan setoran ke rekening tabungan dengan upload bukti transfer.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: multipart/form-data
```

### Request Body (Form Data)

| Parameter           | Type    | Required | Description                                 |
| ------------------- | ------- | -------- | ------------------------------------------- |
| `saving_account_id` | integer | ✅       | ID rekening tabungan                        |
| `amount`            | numeric | ✅       | Jumlah setoran (sesuai minimum saving type) |
| `payment_method_id` | integer | ✅       | ID metode pembayaran                        |
| `transfer_proof`    | file    | ❌       | Bukti transfer (max 5MB)                    |
| `description`       | string  | ❌       | Deskripsi setoran                           |

### Response (Berhasil - 201)

```json
{
    "success": true,
    "message": "Setoran berhasil dilakukan. Menunggu konfirmasi admin.",
    "data": {
        "transaction": {
            "id": 1,
            "reference_number": "TRX24102024ABCD",
            "amount": "500.000,00",
            "amount_raw": 500000.0,
            "balance_after": "2.000.000,00",
            "balance_after_raw": 2000000.0,
            "confirmation_status": "pending",
            "description": "Setoran tabungan",
            "transaction_date": "2024-10-24",
            "created_at": "2024-10-24T10:30:00.000000Z"
        },
        "saving_account": {
            "id": 1,
            "account_number": "TAB-001-2024",
            "new_balance": "2.000.000,00",
            "new_balance_raw": 2000000.0
        }
    }
}
```

### Response (Error - 422)

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": {
        "amount": ["Jumlah setoran minimal 100.000"],
        "saving_account_id": ["Rekening tabungan tidak ditemukan"]
    }
}
```

---

## 5. Riwayat Transaksi

**GET** `/api/savings/transactions`

Mendapatkan riwayat transaksi tabungan dengan filter dan pagination.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: application/json
```

### Query Parameters

| Parameter             | Type    | Required | Description                  |
| --------------------- | ------- | -------- | ---------------------------- |
| `saving_account_id`   | integer | ❌       | Filter berdasarkan rekening  |
| `transaction_type`    | string  | ❌       | Filter jenis transaksi       |
| `confirmation_status` | string  | ❌       | Filter status konfirmasi     |
| `date_from`           | date    | ❌       | Filter dari tanggal          |
| `date_to`             | date    | ❌       | Filter sampai tanggal        |
| `per_page`            | integer | ❌       | Jumlah data per halaman (15) |
| `page`                | integer | ❌       | Nomor halaman                |

### Response (200)

```json
{
    "success": true,
    "message": "Riwayat transaksi berhasil diambil",
    "data": {
        "transactions": [
            {
                "id": 1,
                "reference_number": "TRX24102024ABCD",
                "transaction_type": "sukarela",
                "amount": "500.000,00",
                "amount_raw": 500000.0,
                "balance_after": "2.000.000,00",
                "balance_after_raw": 2000000.0,
                "confirmation_status": "confirmed",
                "description": "Setoran tabungan",
                "transaction_date": "2024-10-24",
                "saving_account": {
                    "id": 1,
                    "account_number": "TAB-001-2024",
                    "saving_type": {
                        "name": "Tabungan Sukarela",
                        "code": "SUKARELA"
                    }
                },
                "payment_method": {
                    "id": 1,
                    "name": "Transfer Bank"
                },
                "created_at": "2024-10-24T10:30:00.000000Z"
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 5,
            "per_page": 15,
            "total": 75,
            "from": 1,
            "to": 15
        }
    }
}
```

---

## 6. Detail Transaksi

**GET** `/api/savings/transactions/{transaction_id}`

Mendapatkan detail lengkap transaksi tertentu.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: application/json
```

### Response (200)

```json
{
    "success": true,
    "message": "Detail transaksi berhasil diambil",
    "data": {
        "id": 1,
        "reference_number": "TRX24102024ABCD",
        "transaction_type": "sukarela",
        "amount": "500.000,00",
        "amount_raw": 500000.0,
        "balance_before": "1.500.000,00",
        "balance_before_raw": 1500000.0,
        "balance_after": "2.000.000,00",
        "balance_after_raw": 2000000.0,
        "confirmation_status": "confirmed",
        "rejection_reason": null,
        "description": "Setoran tabungan",
        "transaction_date": "2024-10-24",
        "transfer_proof_url": "http://127.0.0.1:8000/storage/transfer-proofs/1/proof_1234567890.jpg",
        "saving_account": {
            "id": 1,
            "account_number": "TAB-001-2024",
            "saving_type": {
                "id": 3,
                "name": "Tabungan Sukarela",
                "code": "SUKARELA",
                "description": "Tabungan sukarela anggota"
            }
        },
        "payment_method": {
            "id": 1,
            "name": "Transfer Bank",
            "description": "Transfer melalui bank"
        },
        "member": {
            "id": 1,
            "member_number": "KOPKSB-0001",
            "full_name": "John Doe"
        },
        "created_at": "2024-10-24T10:30:00.000000Z",
        "updated_at": "2024-10-24T10:30:00.000000Z"
    }
}
```

---

## 📊 Data Structure

### Saving Account Object

| Field                   | Type    | Description                 |
| ----------------------- | ------- | --------------------------- |
| `id`                    | integer | ID rekening tabungan        |
| `account_number`        | string  | Nomor rekening tabungan     |
| `balance`               | string  | Saldo saat ini (formatted)  |
| `balance_raw`           | float   | Saldo saat ini (raw)        |
| `total_deposits`        | string  | Total setoran (formatted)   |
| `total_deposits_raw`    | float   | Total setoran (raw)         |
| `total_withdrawals`     | string  | Total penarikan (formatted) |
| `total_withdrawals_raw` | float   | Total penarikan (raw)       |

### Saving Type Object

| Field                | Type    | Description                |
| -------------------- | ------- | -------------------------- |
| `id`                 | integer | ID jenis tabungan          |
| `name`               | string  | Nama jenis tabungan        |
| `code`               | string  | Kode jenis tabungan        |
| `minimum_amount`     | string  | Jumlah minimum (formatted) |
| `minimum_amount_raw` | float   | Jumlah minimum (raw)       |
| `is_mandatory`       | boolean | Apakah wajib               |
| `is_withdrawable`    | boolean | Apakah bisa ditarik        |
| `description`        | string  | Deskripsi jenis tabungan   |

### Transaction Object

| Field                 | Type    | Description                                      |
| --------------------- | ------- | ------------------------------------------------ |
| `id`                  | integer | ID transaksi                                     |
| `reference_number`    | string  | Nomor referensi transaksi                        |
| `transaction_type`    | string  | Jenis transaksi (pokok/wajib/sukarela/penarikan) |
| `amount`              | string  | Jumlah transaksi (formatted)                     |
| `amount_raw`          | float   | Jumlah transaksi (raw)                           |
| `balance_after`       | string  | Saldo setelah transaksi (formatted)              |
| `balance_after_raw`   | float   | Saldo setelah transaksi (raw)                    |
| `confirmation_status` | string  | Status konfirmasi (pending/confirmed/rejected)   |
| `description`         | string  | Deskripsi transaksi                              |
| `transaction_date`    | date    | Tanggal transaksi                                |

### Payment Method Object

| Field         | Type    | Description            |
| ------------- | ------- | ---------------------- |
| `id`          | integer | ID metode pembayaran   |
| `name`        | string  | Nama metode pembayaran |
| `description` | string  | Deskripsi metode       |

---

## 🎯 Jenis Tabungan

### 1. Tabungan Pokok

-   **Wajib** untuk semua anggota
-   **Tidak bisa ditarik** (locked)
-   Minimum amount sesuai aturan koperasi

### 2. Tabungan Wajib

-   **Wajib** dibayar setiap bulan
-   **Bisa ditarik** dengan syarat tertentu
-   Auto-generate setiap bulan

### 3. Tabungan Sukarela

-   **Opsional** untuk anggota
-   **Bisa ditarik** kapan saja
-   Minimum amount sesuai aturan koperasi

---

## 🎯 Status Konfirmasi Transaksi

1. **`pending`** - Menunggu konfirmasi admin
2. **`confirmed`** - Disetujui admin
3. **`rejected`** - Ditolak admin

---

## 🎯 Validasi Minimum Amount

Validasi minimum amount berdasarkan **`minimum_amount`** dari tabel `saving_types`:

-   ✅ **Tabungan Pokok:** Sesuai `minimum_amount` di saving type
-   ✅ **Tabungan Wajib:** Sesuai `minimum_amount` di saving type
-   ✅ **Tabungan Sukarela:** Sesuai `minimum_amount` di saving type
-   ✅ **Jika `minimum_amount = 0`:** Tidak ada validasi minimum

**Contoh:**

-   Saving Type "Tabungan Pokok" dengan `minimum_amount = 100000`
-   Setoran minimal: **Rp 100.000**
-   Error jika setoran < Rp 100.000

---

## 🎯 Format Reference Number

Format reference number untuk transaksi: **`TRX{DDMMYYYY}{ABCD}`**

-   **`TRX`** - Prefix tetap
-   **`DD`** - Tanggal (2 digit)
-   **`MM`** - Bulan (2 digit)
-   **`YYYY`** - Tahun (4 digit)
-   **`ABCD`** - Random string 4 karakter

**Contoh:** `TRX24102024ABCD` (24 Oktober 2024)

---

## 🎯 Jenis Transaksi

1. **`pokok`** - Transaksi tabungan pokok
2. **`wajib`** - Transaksi tabungan wajib
3. **`sukarela`** - Transaksi tabungan sukarela
4. **`penarikan`** - Transaksi penarikan

---

## 🚀 Ready to Use!

API fitur simpanan fase 2 sudah siap digunakan! Endpoint transaksi setoran memberikan kemampuan lengkap untuk melakukan setoran dan melihat riwayat transaksi. 🎉
