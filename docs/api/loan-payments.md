# Loan Payments API

API untuk mengelola pembayaran angsuran pinjaman.

## Endpoints

### 1. List Loan Payments

**GET** `/api/loans/{loan_id}/payments`

Mengambil daftar pembayaran angsuran untuk pinjaman tertentu.

#### Parameters

-   `loan_id` (path, required): ID pinjaman
-   `per_page` (query, optional): Jumlah data per halaman (default: 15)

#### Response

```json
{
    "success": true,
    "message": "Daftar pembayaran pinjaman berhasil diambil",
    "data": {
        "loan": {
            "id": 1,
            "loan_number": "LOAN20251027ABCD",
            "amount": 1000000,
            "term_months": 12,
            "status": "approved",
            "member": {
                "id": 12,
                "name": "John Doe",
                "member_number": "2025001001"
            },
            "loan_type": {
                "id": 1,
                "name": "Pinjaman Modal Usaha",
                "code": "PMU"
            }
        },
        "payments": [
            {
                "id": 1,
                "reference_number": "PAY20251115ABCD",
                "amount": 85000,
                "payment_method": {
                    "id": 1,
                    "name": "Transfer Bank"
                },
                "transfer_proof": "loan-payments/1/proof_1234567890.jpg",
                "status": "confirmed",
                "payment_date": "2025-11-15",
                "schedule": {
                    "id": 1,
                    "installment_number": 1,
                    "due_date": "2025-11-27",
                    "total_amount": 85000
                },
                "processed_by": {
                    "id": 1,
                    "name": "Admin Koperasi"
                },
                "processed_at": "2025-11-15T14:30:00.000000Z",
                "created_at": "2025-11-15T10:00:00.000000Z",
                "updated_at": "2025-11-15T14:30:00.000000Z"
            },
            {
                "id": 2,
                "reference_number": "PAY20251215EFGH",
                "amount": 85000,
                "payment_method": {
                    "id": 2,
                    "name": "Cash"
                },
                "transfer_proof": null,
                "status": "pending",
                "payment_date": "2025-12-15",
                "schedule": {
                    "id": 2,
                    "installment_number": 2,
                    "due_date": "2025-12-27",
                    "total_amount": 85000
                },
                "processed_by": null,
                "processed_at": null,
                "created_at": "2025-12-15T10:00:00.000000Z",
                "updated_at": "2025-12-15T10:00:00.000000Z"
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 15,
            "total": 2,
            "from": 1,
            "to": 2
        }
    }
}
```

### 2. Detail Loan Payment

**GET** `/api/loans/{loan_id}/payments/{payment_id}`

Mengambil detail pembayaran angsuran tertentu.

#### Parameters

-   `loan_id` (path, required): ID pinjaman
-   `payment_id` (path, required): ID pembayaran

#### Response

```json
{
    "success": true,
    "message": "Detail pembayaran pinjaman berhasil diambil",
    "data": {
        "loan": {
            "id": 1,
            "loan_number": "LOAN20251027ABCD",
            "amount": 1000000,
            "term_months": 12,
            "status": "approved"
        },
        "payment": {
            "id": 1,
            "reference_number": "PAY20251115ABCD",
            "amount": 85000,
            "payment_method": {
                "id": 1,
                "name": "Transfer Bank",
                "type": "bank_transfer",
                "description": "Transfer melalui bank"
            },
            "transfer_proof": "loan-payments/1/proof_1234567890.jpg",
            "status": "confirmed",
            "payment_date": "2025-11-15",
            "schedule": {
                "id": 1,
                "installment_number": 1,
                "due_date": "2025-11-27",
                "principal_amount": 83333.33,
                "interest_amount": 1666.67,
                "total_amount": 85000,
                "status": "paid"
            },
            "processed_by": {
                "id": 1,
                "name": "Admin Koperasi"
            },
            "processed_at": "2025-11-15T14:30:00.000000Z",
            "created_at": "2025-11-15T10:00:00.000000Z",
            "updated_at": "2025-11-15T14:30:00.000000Z"
        }
    }
}
```

### 3. Create Loan Payment

**POST** `/api/loans/{loan_id}/payments`

Membuat pembayaran angsuran baru.

#### Parameters

-   `loan_id` (path, required): ID pinjaman

#### Request Body

```json
{
    "schedule_id": 1,
    "amount": 85000,
    "payment_method_id": 1,
    "transfer_proof": "file",
    "payment_date": "2025-11-15"
}
```

#### Request Body Fields

| Field               | Type    | Required | Description                                                   |
| ------------------- | ------- | -------- | ------------------------------------------------------------- |
| `schedule_id`       | integer | Yes      | ID jadwal angsuran yang akan dibayar                          |
| `amount`            | float   | Yes      | Jumlah pembayaran (harus sesuai dengan total_amount schedule) |
| `payment_method_id` | integer | Yes      | ID metode pembayaran                                          |
| `transfer_proof`    | file    | No       | Bukti transfer (jpg, jpeg, png, pdf, max: 2MB)                |
| `payment_date`      | date    | No       | Tanggal pembayaran (default: hari ini)                        |

#### Response

```json
{
    "success": true,
    "message": "Pembayaran angsuran berhasil dibuat. Menunggu konfirmasi admin.",
    "data": {
        "payment": {
            "id": 3,
            "reference_number": "PAY20251215IJKL",
            "amount": 85000,
            "status": "pending",
            "payment_date": "2025-12-15",
            "created_at": "2025-12-15T10:00:00.000000Z"
        },
        "schedule": {
            "id": 3,
            "installment_number": 3,
            "due_date": "2026-01-27",
            "total_amount": 85000,
            "remaining_amount": 0,
            "status": "pending"
        },
        "payment_instruction": {
            "mode": "automatic",
            "provider": "btn",
            "channel": "virtual_account",
            "session_id": 15,
            "virtual_account_no": "96663800000000002",
            "amount": 85000,
            "expired_at": "2026-07-16T12:30:00+07:00",
            "status": "pending",
            "va_strategy": "dynamic",
            "is_primary_va": false
        }
    }
}
```

> Untuk metode **automatic**, instruksi VA ada di `payment_instruction` (bukan di `payment`, karena key `payment` sudah dipakai objek cicilan). FE wajib menampilkan `virtual_account_no`. Detail: [payment-gateway.md](./payment-gateway.md).
> Untuk metode **manual**, `payment_instruction` tidak dikirim.

## Data Structure

### Payment Object

| Field              | Type         | Description                                              |
| ------------------ | ------------ | -------------------------------------------------------- |
| `id`               | integer      | ID pembayaran                                            |
| `reference_number` | string       | Nomor referensi pembayaran (format: PAY{YYYYMMDD}{ABCD}) |
| `amount`           | float        | Jumlah pembayaran                                        |
| `payment_method`   | object       | Metode pembayaran yang digunakan                         |
| `transfer_proof`   | string\|null | Path file bukti transfer                                 |
| `status`           | string       | Status pembayaran (`pending`, `confirmed`, `rejected`)   |
| `payment_date`     | string       | Tanggal pembayaran (YYYY-MM-DD)                          |
| `schedule`         | object\|null | Jadwal angsuran yang dibayar                             |
| `processed_by`     | object\|null | Admin yang memproses pembayaran                          |
| `processed_at`     | string\|null | Tanggal diproses                                         |
| `created_at`       | string       | Tanggal dibuat                                           |
| `updated_at`       | string       | Tanggal diupdate                                         |

## Error Responses

### 404 - Loan Not Found

```json
{
    "success": false,
    "message": "Pinjaman tidak ditemukan"
}
```

### 404 - Payment Not Found

```json
{
    "success": false,
    "message": "Pembayaran pinjaman tidak ditemukan"
}
```

### 404 - Schedule Not Found

```json
{
    "success": false,
    "message": "Jadwal angsuran tidak ditemukan untuk pinjaman ini"
}
```

### 422 - Loan Status Invalid

```json
{
    "success": false,
    "message": "Pinjaman belum dapat dibayar. Status pinjaman harus approved atau active."
}
```

### 422 - Schedule Already Paid

```json
{
    "success": false,
    "message": "Jadwal angsuran ini sudah lunas"
}
```

### 422 - Amount Must Be Exact

```json
{
    "success": false,
    "message": "Jumlah pembayaran harus sesuai dengan total angsuran. Partial payment tidak didukung."
}
```

### 422 - Validation Error

```json
{
    "success": false,
    "message": "The given data was invalid.",
    "errors": {
        "schedule_id": ["The schedule id field is required."],
        "amount": ["The amount field is required."],
        "payment_method_id": ["The payment method id field is required."]
    }
}
```

## Business Rules

1. **Loan Status**: Hanya pinjaman dengan status `approved` atau `active` yang dapat dibayar
2. **Schedule Status**: Jadwal angsuran dengan status `paid` tidak dapat dibayar lagi
3. **Payment Amount**: Jumlah pembayaran harus sesuai persis dengan `total_amount` dari jadwal angsuran (tidak mendukung partial payment)
4. **Confirmation**: Semua pembayaran memerlukan konfirmasi admin sebelum dianggap valid
5. **File Upload**: Bukti transfer bersifat opsional tetapi disarankan untuk metode pembayaran tertentu

## Notes

-   Hanya anggota pemilik pinjaman yang dapat membuat pembayaran
-   Nomor referensi pembayaran di-generate otomatis dengan format `PAY{YYYYMMDD}{ABCD}`
-   Pembayaran dibuat dengan status `pending` dan menunggu konfirmasi admin
-   Jika `payment_date` tidak dikirim, akan menggunakan tanggal hari ini
-   Setelah admin mengkonfirmasi, status jadwal angsuran akan diupdate otomatis
-   File bukti transfer akan disimpan di folder `storage/app/public/loan-payments/{loan_id}/`
