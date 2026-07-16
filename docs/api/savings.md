# 🏦 Savings API

Dokumentasi lengkap untuk endpoint fitur simpanan anggota.

## 📋 Daftar Endpoint

-   [Daftar Rekening Tabungan](#1-daftar-rekening-tabungan)
-   [Detail Rekening Tabungan](#2-detail-rekening-tabungan)
-   [Total Saldo](#3-total-saldo)
-   [Setoran Tabungan](#4-setoran-tabungan)
-   [Riwayat Transaksi](#5-riwayat-transaksi)
-   [Detail Transaksi](#6-detail-transaksi)
-   [Daftar Tagihan Wajib](#7-daftar-tagihan-wajib)
-   [Detail Tagihan Wajib](#8-detail-tagihan-wajib)
-   [Bayar Tagihan Wajib](#9-bayar-tagihan-wajib)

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
                "balance": 1500000.0,
                "total_deposits": 2000000.0,
                "total_withdrawals": 500000.0,
                "total_withdrawals": 500000.0,
                "saving_type": {
                    "id": 1,
                    "name": "Tabungan Pokok",
                    "code": "POKOK",
                    "minimum_amount": 100000.0,
                    "minimum_amount": 100000.0,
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
        "total_balance": 5250000.0,
        "total_balance": 5250000.0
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
        "balance": 1500000.0,
        "total_deposits": 2000000.0,
        "total_withdrawals": 500000.0,
        "total_withdrawals": 500000.0,
        "saving_type": {
            "id": 1,
            "name": "Tabungan Pokok",
            "code": "POKOK",
            "minimum_amount": 100000.0,
            "minimum_amount": 100000.0,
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
                "amount": 500000.0,
                "balance_after": "1.500.000,00",
                "balance_after": 1500000.0,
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
        "total_balance": 5250000.0,
        "total_balance": 5250000.0,
        "total_deposits": 6000000.0,
        "total_withdrawals": 750000.0,
        "total_withdrawals": 750000.0,
        "total_accounts": 3,
        "balance_by_type": [
            {
                "saving_type": {
                    "id": 1,
                    "name": "Tabungan Pokok",
                    "code": "POKOK"
                },
                "balance": 1500000.0,
                "account_count": 1
            },
            {
                "saving_type": {
                    "id": 2,
                    "name": "Tabungan Wajib",
                    "code": "WAJIB"
                },
                "balance": "2.000.000,00",
                "balance": 2000000.0,
                "account_count": 1
            },
            {
                "saving_type": {
                    "id": 3,
                    "name": "Tabungan Sukarela",
                    "code": "SUKARELA"
                },
                "balance": "1.750.000,00",
                "balance": 1750000.0,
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

| Field               | Type    | Description                 |
| ------------------- | ------- | --------------------------- |
| `id`                | integer | ID rekening tabungan        |
| `account_number`    | string  | Nomor rekening tabungan     |
| `balance`           | string  | Saldo saat ini (formatted)  |
| `balance`           | float   | Saldo saat ini (raw)        |
| `total_deposits`    | string  | Total setoran (formatted)   |
| `total_deposits`    | float   | Total setoran (raw)         |
| `total_withdrawals` | string  | Total penarikan (formatted) |
| `total_withdrawals` | float   | Total penarikan (raw)       |

### Saving Type Object

| Field             | Type    | Description                |
| ----------------- | ------- | -------------------------- |
| `id`              | integer | ID jenis tabungan          |
| `name`            | string  | Nama jenis tabungan        |
| `code`            | string  | Kode jenis tabungan        |
| `minimum_amount`  | string  | Jumlah minimum (formatted) |
| `minimum_amount`  | float   | Jumlah minimum (raw)       |
| `is_mandatory`    | boolean | Apakah wajib               |
| `is_withdrawable` | boolean | Apakah bisa ditarik        |
| `description`     | string  | Deskripsi jenis tabungan   |

### Transaction Object

| Field                 | Type    | Description                                      |
| --------------------- | ------- | ------------------------------------------------ |
| `id`                  | integer | ID transaksi                                     |
| `reference_number`    | string  | Nomor referensi transaksi                        |
| `transaction_type`    | string  | Jenis transaksi (pokok/wajib/sukarela/penarikan) |
| `amount`              | string  | Jumlah transaksi (formatted)                     |
| `amount`              | float   | Jumlah transaksi (raw)                           |
| `balance_after`       | string  | Saldo setelah transaksi (formatted)              |
| `balance_after`       | float   | Saldo setelah transaksi (raw)                    |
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

**Note:**

-   **Saldo rekening tabungan akan diupdate setelah admin mengkonfirmasi transaksi**
-   **Transaksi akan memiliki status `pending` sampai admin mengkonfirmasi**
-   **Jika admin menolak transaksi, saldo tidak akan berubah**
-   **Jika `payment_method` bertipe automatic (VA gateway):** response menyertakan `data.payment` berisi `virtual_account_no` yang **wajib ditampilkan FE**. Bukti transfer opsional. Lihat [payment-gateway.md](./payment-gateway.md).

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
            "amount": 500000.0,
            "balance_after": "2.000.000,00",
            "balance_after": 2000000.0,
            "confirmation_status": "pending",
            "description": "Setoran tabungan",
            "transaction_date": "2024-10-24",
            "created_at": "2024-10-24T10:30:00.000000Z"
        },
        "saving_account": {
            "id": 1,
            "account_number": "TAB-001-2024",
            "current_balance": "1.500.000,00",
            "current_balance": 1500000.0,
            "expected_balance": "2.000.000,00",
            "expected_balance": 2000000.0,
            "note": "Balance akan diupdate setelah admin mengkonfirmasi transaksi"
        },
        "payment": {
            "mode": "automatic",
            "provider": "btn",
            "channel": "virtual_account",
            "session_id": 12,
            "virtual_account_no": "96663000000000001",
            "amount": 500000,
            "expired_at": "2026-07-16T12:30:00+07:00",
            "status": "pending",
            "va_strategy": "primary",
            "is_primary_va": true
        }
    }
}
```

> Objek `payment` hanya muncul jika metode pembayaran `payment_mode = automatic`. Untuk metode manual, field ini tidak dikirim.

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
                "amount": 500000.0,
                "balance_after": "2.000.000,00",
                "balance_after": 2000000.0,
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
        "amount": 500000.0,
        "balance_before": "1.500.000,00",
        "balance_before": 1500000.0,
        "balance_after": "2.000.000,00",
        "balance_after": 2000000.0,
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

| Field               | Type    | Description                 |
| ------------------- | ------- | --------------------------- |
| `id`                | integer | ID rekening tabungan        |
| `account_number`    | string  | Nomor rekening tabungan     |
| `balance`           | string  | Saldo saat ini (formatted)  |
| `balance`           | float   | Saldo saat ini (raw)        |
| `total_deposits`    | string  | Total setoran (formatted)   |
| `total_deposits`    | float   | Total setoran (raw)         |
| `total_withdrawals` | string  | Total penarikan (formatted) |
| `total_withdrawals` | float   | Total penarikan (raw)       |

### Saving Type Object

| Field             | Type    | Description                |
| ----------------- | ------- | -------------------------- |
| `id`              | integer | ID jenis tabungan          |
| `name`            | string  | Nama jenis tabungan        |
| `code`            | string  | Kode jenis tabungan        |
| `minimum_amount`  | string  | Jumlah minimum (formatted) |
| `minimum_amount`  | float   | Jumlah minimum (raw)       |
| `is_mandatory`    | boolean | Apakah wajib               |
| `is_withdrawable` | boolean | Apakah bisa ditarik        |
| `description`     | string  | Deskripsi jenis tabungan   |

### Transaction Object

| Field                 | Type    | Description                                      |
| --------------------- | ------- | ------------------------------------------------ |
| `id`                  | integer | ID transaksi                                     |
| `reference_number`    | string  | Nomor referensi transaksi                        |
| `transaction_type`    | string  | Jenis transaksi (pokok/wajib/sukarela/penarikan) |
| `amount`              | string  | Jumlah transaksi (formatted)                     |
| `amount`              | float   | Jumlah transaksi (raw)                           |
| `balance_after`       | string  | Saldo setelah transaksi (formatted)              |
| `balance_after`       | float   | Saldo setelah transaksi (raw)                    |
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

---

## 7. Daftar Tagihan Wajib

**GET** `/api/savings/obligations`

Mendapatkan daftar tagihan wajib dengan filter dan pagination.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: application/json
```

### Query Parameters

| Parameter        | Type    | Required | Description                          |
| ---------------- | ------- | -------- | ------------------------------------ |
| `status`         | string  | ❌       | Filter status (pending/paid/overdue) |
| `period_year`    | integer | ❌       | Filter berdasarkan tahun             |
| `period_month`   | integer | ❌       | Filter berdasarkan bulan             |
| `saving_type_id` | integer | ❌       | Filter berdasarkan jenis tabungan    |
| `per_page`       | integer | ❌       | Jumlah data per halaman (15)         |
| `page`           | integer | ❌       | Nomor halaman                        |

### Response (200)

```json
{
    "success": true,
    "message": "Daftar tagihan wajib berhasil diambil",
    "data": {
        "obligations": [
            {
                "id": 1,
                "period_year": 2024,
                "period_month": 10,
                "period_display": "Oktober 2024",
                "obligated_amount": "100.000,00",
                "obligated_amount": 100000.0,
                "paid_amount": "50.000,00",
                "paid_amount": 50000.0,
                "remaining_amount": "50.000,00",
                "remaining_amount": 50000.0,
                "status": "pending",
                "status_display": "Belum Lunas",
                "paid_off_date": null,
                "saving_type": {
                    "id": 2,
                    "name": "Tabungan Wajib",
                    "code": "WAJIB",
                    "description": "Tabungan wajib bulanan"
                },
                "created_at": "2024-10-01T00:00:00.000000Z",
                "updated_at": "2024-10-15T10:30:00.000000Z"
            }
        ],
        "summary": {
            "total_obligations": 12,
            "total_obligated_amount": "1.200.000,00",
            "total_obligated_amount": 1200000.0,
            "total_paid_amount": "600.000,00",
            "total_paid_amount": 600000.0,
            "total_remaining_amount": "600.000,00",
            "total_remaining_amount": 600000.0
        },
        "pagination": {
            "current_page": 1,
            "last_page": 2,
            "per_page": 15,
            "total": 12,
            "from": 1,
            "to": 12
        }
    }
}
```

---

## 8. Detail Tagihan Wajib

**GET** `/api/savings/obligations/{obligation_id}`

Mendapatkan detail lengkap tagihan wajib beserta riwayat pembayaran.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: application/json
```

### Response (200)

```json
{
    "success": true,
    "message": "Detail tagihan wajib berhasil diambil",
    "data": {
        "id": 1,
        "period_year": 2024,
        "period_month": 10,
        "period_display": "Oktober 2024",
        "obligated_amount": "100.000,00",
        "obligated_amount": 100000.0,
        "paid_amount": "50.000,00",
        "paid_amount": 50000.0,
        "remaining_amount": "50.000,00",
        "remaining_amount": 50000.0,
        "status": "pending",
        "status_display": "Belum Lunas",
        "paid_off_date": null,
        "saving_type": {
            "id": 2,
            "name": "Tabungan Wajib",
            "code": "WAJIB",
            "description": "Tabungan wajib bulanan",
            "is_mandatory": true,
            "is_withdrawable": false
        },
        "member": {
            "id": 1,
            "member_number": "KOPKSB-0001",
            "full_name": "John Doe"
        },
        "transactions": [
            {
                "id": 1,
                "reference_number": "TRX15102024ABCD",
                "amount": "50.000,00",
                "amount": 50000.0,
                "confirmation_status": "confirmed",
                "description": "Pembayaran tagihan wajib",
                "transaction_date": "2024-10-15",
                "payment_method": {
                    "id": 1,
                    "name": "Transfer Bank"
                },
                "created_at": "2024-10-15T10:30:00.000000Z"
            }
        ],
        "created_at": "2024-10-01T00:00:00.000000Z",
        "updated_at": "2024-10-15T10:30:00.000000Z"
    }
}
```

---

## 9. Bayar Tagihan Wajib

**POST** `/api/savings/obligations/pay`

Melakukan pembayaran tagihan wajib (satu atau multiple tagihan) dengan upload bukti transfer.

### Headers

```
Authorization: Bearer {access_token}
Content-Type: multipart/form-data
```

### Request Body (Form Data)

| Parameter           | Type    | Required | Description                    |
| ------------------- | ------- | -------- | ------------------------------ |
| `obligation_ids`    | array   | ✅       | Array ID tagihan wajib (min 1) |
| `payment_method_id` | integer | ✅       | ID metode pembayaran           |
| `transfer_proof`    | file    | ❌       | Bukti transfer (max 5MB)       |
| `description`       | string  | ❌       | Deskripsi pembayaran           |

**Note:**

-   Untuk **single payment**: `obligation_ids: [6]`
-   Untuk **bulk payment**: `obligation_ids: [6, 7, 8]`
-   **Status obligation akan tetap "pending" sampai admin mengkonfirmasi transaksi**
-   **Saldo rekening tabungan akan diupdate setelah admin mengkonfirmasi transaksi**
-   **Jika metode automatic (VA):** response menyertakan `data.payment` — FE wajib menampilkan `virtual_account_no`. Lihat [payment-gateway.md](./payment-gateway.md).

### Response (Berhasil - 201)

#### Single Payment Response

```json
{
    "success": true,
    "message": "Pembayaran tagihan wajib berhasil dilakukan. Menunggu konfirmasi admin.",
    "data": {
        "transaction": {
            "id": 2,
            "reference_number": "TRX24102024EFGH",
            "amount": "50.000,00",
            "amount": 50000.0,
            "confirmation_status": "pending",
            "description": "Pembayaran tagihan wajib",
            "transaction_date": "2024-10-24",
            "created_at": "2024-10-24T14:30:00.000000Z"
        },
        "obligation": {
            "id": 1,
            "period_display": "Oktober 2024",
            "paid_amount": "100.000,00",
            "paid_amount": 100000.0,
            "remaining_amount": "0,00",
            "remaining_amount": 0.0,
            "status": "paid",
            "status_display": "Lunas",
            "paid_off_date": "2024-10-24"
        },
        "saving_account": {
            "id": 2,
            "account_number": "TAB-002-2024",
            "new_balance": "100.000,00",
            "new_balance": 100000.0
        }
    }
}
```

#### Bulk Payment Response

```json
{
    "success": true,
    "message": "Pembayaran multiple tagihan wajib berhasil dilakukan. Menunggu konfirmasi admin.",
    "data": {
        "transactions": [
            {
                "id": 2,
                "reference_number": "TRX24102024EFGH",
                "amount": "20.000,00",
                "amount": 20000.0,
                "confirmation_status": "pending",
                "description": "Pembayaran tagihan wajib",
                "transaction_date": "2024-10-24",
                "created_at": "2024-10-24T14:30:00.000000Z"
            },
            {
                "id": 3,
                "reference_number": "TRX24102024IJKL",
                "amount": "20.000,00",
                "amount": 20000.0,
                "confirmation_status": "pending",
                "description": "Pembayaran tagihan wajib",
                "transaction_date": "2024-10-24",
                "created_at": "2024-10-24T14:30:00.000000Z"
            }
        ],
        "obligations": [
            {
                "id": 6,
                "period_display": "Oktober 2025",
                "paid_amount": "20.000,00",
                "paid_amount": 20000.0,
                "remaining_amount": "0,00",
                "remaining_amount": 0.0,
                "status": "pending",
                "paid_off_date": null
            },
            {
                "id": 7,
                "period_display": "Oktober 2025",
                "paid_amount": "20.000,00",
                "paid_amount": 20000.0,
                "remaining_amount": "0,00",
                "remaining_amount": 0.0,
                "status": "pending",
                "paid_off_date": null
            }
        ],
        "saving_accounts": [
            {
                "id": 1,
                "account_number": "TAB-001-2024",
                "current_balance": "20.000,00",
                "current_balance": 20000.0,
                "note": "Balance akan diupdate setelah admin mengkonfirmasi transaksi"
            },
            {
                "id": 2,
                "account_number": "TAB-002-2024",
                "current_balance": "20.000,00",
                "current_balance": 20000.0,
                "note": "Balance akan diupdate setelah admin mengkonfirmasi transaksi"
            }
        ],
        "summary": {
            "total_obligations_paid": 2,
            "total_amount": "40.000,00",
            "total_amount": 40000.0,
            "total_transactions": 2
        }
    }
}
```

### Response (Error - 422)

```json
{
    "success": false,
    "message": "Jumlah pembayaran tidak boleh melebihi sisa tagihan"
}
```

---

## 📊 Data Structure

### Saving Obligation Object

| Field              | Type    | Description                      |
| ------------------ | ------- | -------------------------------- |
| `id`               | integer | ID tagihan wajib                 |
| `period_year`      | integer | Tahun periode                    |
| `period_month`     | integer | Bulan periode                    |
| `period_display`   | string  | Periode dalam format Indonesia   |
| `obligated_amount` | string  | Jumlah wajib (formatted)         |
| `obligated_amount` | float   | Jumlah wajib (raw)               |
| `paid_amount`      | string  | Jumlah sudah dibayar (formatted) |
| `paid_amount`      | float   | Jumlah sudah dibayar (raw)       |
| `remaining_amount` | string  | Sisa tagihan (formatted)         |
| `remaining_amount` | float   | Sisa tagihan (raw)               |
| `status`           | string  | Status tagihan                   |
| `paid_off_date`    | date    | Tanggal lunas                    |

### Saving Account Object

| Field               | Type    | Description                 |
| ------------------- | ------- | --------------------------- |
| `id`                | integer | ID rekening tabungan        |
| `account_number`    | string  | Nomor rekening tabungan     |
| `balance`           | string  | Saldo saat ini (formatted)  |
| `balance`           | float   | Saldo saat ini (raw)        |
| `total_deposits`    | string  | Total setoran (formatted)   |
| `total_deposits`    | float   | Total setoran (raw)         |
| `total_withdrawals` | string  | Total penarikan (formatted) |
| `total_withdrawals` | float   | Total penarikan (raw)       |

### Saving Type Object

| Field             | Type    | Description                |
| ----------------- | ------- | -------------------------- |
| `id`              | integer | ID jenis tabungan          |
| `name`            | string  | Nama jenis tabungan        |
| `code`            | string  | Kode jenis tabungan        |
| `minimum_amount`  | string  | Jumlah minimum (formatted) |
| `minimum_amount`  | float   | Jumlah minimum (raw)       |
| `is_mandatory`    | boolean | Apakah wajib               |
| `is_withdrawable` | boolean | Apakah bisa ditarik        |
| `description`     | string  | Deskripsi jenis tabungan   |

### Transaction Object

| Field                 | Type    | Description                                      |
| --------------------- | ------- | ------------------------------------------------ |
| `id`                  | integer | ID transaksi                                     |
| `reference_number`    | string  | Nomor referensi transaksi                        |
| `transaction_type`    | string  | Jenis transaksi (pokok/wajib/sukarela/penarikan) |
| `amount`              | string  | Jumlah transaksi (formatted)                     |
| `amount`              | float   | Jumlah transaksi (raw)                           |
| `balance_after`       | string  | Saldo setelah transaksi (formatted)              |
| `balance_after`       | float   | Saldo setelah transaksi (raw)                    |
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

## 🎯 Status Tagihan Wajib

1. **`pending`** - Belum lunas
2. **`paid`** - Lunas
3. **`overdue`** - Terlambat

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

API fitur simpanan fase 3 sudah siap digunakan! Endpoint simpanan wajib memberikan kemampuan lengkap untuk melihat tagihan wajib dan melakukan pembayaran. 🎉
