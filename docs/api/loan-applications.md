# Loan Applications API Documentation

## Overview

API untuk mengelola pengajuan pinjaman (loan applications) anggota koperasi.

## Base URL

```
{{base_url}}/api/loans
```

## Authentication

Semua endpoint memerlukan authentication token:

```
Authorization: Bearer {user_token}
```

---

## Endpoints

### 1. Get Loan Applications List

**GET** `/api/loans`

Mengambil daftar pengajuan pinjaman anggota.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Query Parameters

-   `per_page` (integer, optional): Jumlah data per halaman (default: 15)
-   `status` (string, optional): Filter berdasarkan status (`pending`, `approved`, `rejected`, `active`, `completed`, `defaulted`, `cancelled`)

#### Response Success (200)

```json
{
    "success": true,
    "message": "Daftar pengajuan pinjaman berhasil diambil",
    "data": {
        "loans": [
            {
                "id": 1,
                "loan_number": "LOAN20250110ABCD",
                "loan_type": {
                    "id": 1,
                    "name": "Pinjaman Modal Usaha",
                    "code": "PMU"
                },
                "amount": 5000000,
                "term_months": 12,
                "interest_rate": 0.02,
                "admin_fee": 50000,
                "total_loan_amount": 5200000,
                "purpose": "Modal usaha toko kelontong",
                "member_bank_account": {
                    "id": 1,
                    "bank_name": "Bank Mandiri",
                    "account_number": "1234567890",
                    "account_holder_name": "Budi Santoso"
                },
                "status": "pending",
                "application_date": "2025-01-10",
                "approval_date": null,
                "disbursement_date": null,
                "notes": null
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 15,
            "total": 1,
            "from": 1,
            "to": 1
        }
    }
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil daftar pengajuan pinjaman",
    "error": "Database connection error"
}
```

---

### 2. Get Loan Application Detail

**GET** `/api/loans/{id}`

Mengambil detail pengajuan pinjaman berdasarkan ID.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID pengajuan pinjaman

#### Response Success (200)

```json
{
    "success": true,
    "message": "Detail pengajuan pinjaman berhasil diambil",
    "data": {
        "id": 1,
        "loan_number": "LOAN20250110ABCD",
        "loan_type": {
            "id": 1,
            "name": "Pinjaman Modal Usaha",
            "code": "PMU",
            "description": "Pinjaman untuk modal usaha dengan bunga rendah"
        },
        "amount": 5000000,
        "term_months": 12,
        "interest_rate": 0.02,
        "admin_fee": 50000,
        "total_loan_amount": 5200000,
        "purpose": "Modal usaha toko kelontong",
        "member_bank_account": {
            "id": 1,
            "bank_name": "Bank Mandiri",
            "account_number": "1234567890",
            "account_holder_name": "Budi Santoso"
        },
        "status": "pending",
        "application_date": "2025-01-10 10:30:00",
        "approved_at": null,
        "disbursed_at": null,
        "notes": null,
        "loan_schedules": [
            {
                "id": 1,
                "installment_number": 1,
                "due_date": "2025-02-10",
                "principal_amount": 416666.67,
                "interest_amount": 100000,
                "total_amount": 516666.67,
                "status": "pending",
                "paid_at": null
            },
            {
                "id": 2,
                "installment_number": 2,
                "due_date": "2025-03-10",
                "principal_amount": 416666.67,
                "interest_amount": 100000,
                "total_amount": 516666.67,
                "status": "pending",
                "paid_at": null
            }
        ]
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Pengajuan pinjaman tidak ditemukan"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil detail pengajuan pinjaman",
    "error": "Database connection error"
}
```

---

### 3. Calculate Loan Estimate

**GET** `/api/loans/estimate`

Menghitung estimasi detail pinjaman sebelum pengajuan. Endpoint ini berguna untuk menampilkan preview perhitungan pinjaman kepada user sebelum mereka mengajukan pinjaman.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Query Parameters

-   `loan_type_id` (integer, required): ID jenis pinjaman
-   `amount` (number, required): Jumlah pinjaman
-   `term_months` (integer, required): Jangka waktu pinjaman (1-60 bulan)

#### Response Success (200)

```json
{
    "success": true,
    "message": "Estimasi pinjaman berhasil dihitung",
    "data": {
        "loan_type": {
            "id": 1,
            "name": "Pinjaman Modal Usaha",
            "code": "PMU",
            "interest_rate": 2.0,
            "admin_fee": 50000
        },
        "loan_details": {
            "amount": 10000000,
            "term_months": 12,
            "interest_rate": 2.0,
            "admin_fee": 50000,
            "amount_received": 9950000,
            "monthly_principal": 833333.33,
            "monthly_interest": 200000,
            "monthly_payment": 1033333.33,
            "total_interest": 2400000,
            "total_payment": 12400000
        },
        "schedules": [
            {
                "installment_number": 1,
                "due_date": "2025-12-30",
                "principal_amount": 833334,
                "interest_amount": 200000,
                "total_amount": 1033334
            },
            {
                "installment_number": 2,
                "due_date": "2026-01-30",
                "principal_amount": 833334,
                "interest_amount": 200000,
                "total_amount": 1033334
            },
            {
                "installment_number": 3,
                "due_date": "2026-02-28",
                "principal_amount": 833334,
                "interest_amount": 200000,
                "total_amount": 1033334
            }
        ]
    }
}
```

#### Field Descriptions

| Field                            | Type    | Description                                       |
| -------------------------------- | ------- | ------------------------------------------------- |
| `loan_type`                      | object  | Informasi jenis pinjaman                          |
| `loan_details`                   | object  | Detail perhitungan pinjaman                       |
| `loan_details.amount`            | number  | Jumlah pinjaman                                   |
| `loan_details.term_months`       | integer | Jangka waktu pinjaman (bulan)                     |
| `loan_details.interest_rate`     | number  | Tingkat bunga (persentase)                        |
| `loan_details.admin_fee`         | number  | Biaya administrasi                                |
| `loan_details.amount_received`   | number  | Jumlah yang diterima (setelah dipotong admin fee) |
| `loan_details.monthly_principal` | number  | Pokok per bulan                                   |
| `loan_details.monthly_interest`  | number  | Bunga per bulan                                   |
| `loan_details.monthly_payment`   | number  | Total angsuran per bulan                          |
| `loan_details.total_interest`    | number  | Total bunga keseluruhan                           |
| `loan_details.total_payment`     | number  | Total pembayaran keseluruhan                      |
| `schedules`                      | array   | Jadwal angsuran per bulan                         |
| `schedules[].installment_number` | integer | Nomor angsuran                                    |
| `schedules[].due_date`           | string  | Tanggal jatuh tempo (YYYY-MM-DD)                  |
| `schedules[].principal_amount`   | number  | Jumlah pokok untuk angsuran ini                   |
| `schedules[].interest_amount`    | number  | Jumlah bunga untuk angsuran ini                   |
| `schedules[].total_amount`       | number  | Total pembayaran untuk angsuran ini               |

#### Response Error (400)

```json
{
    "success": false,
    "message": "Jumlah pinjaman harus antara Rp 1.000.000 - Rp 50.000.000"
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Jenis pinjaman tidak ditemukan atau tidak aktif"
}
```

#### Response Error (422)

```json
{
    "success": false,
    "message": "Data tidak valid",
    "errors": {
        "loan_type_id": ["The loan type id field is required."],
        "amount": ["The amount field is required."],
        "term_months": ["The term months must be between 1 and 60."]
    }
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal menghitung estimasi pinjaman",
    "error": "Database connection error"
}
```

---

### 4. Create Loan Application

**POST** `/api/loans`

Membuat pengajuan pinjaman baru.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Request Body

```json
{
    "loan_type_id": 1,
    "amount": 5000000,
    "term_months": 12,
    "purpose": "Modal usaha toko kelontong",
    "member_bank_account_id": 1,
    "collateral_file": "file_upload"
}
```

#### Field Descriptions

| Field                    | Type    | Required | Description                           |
| ------------------------ | ------- | -------- | ------------------------------------- |
| `loan_type_id`           | integer | Yes      | ID jenis pinjaman                     |
| `amount`                 | number  | Yes      | Jumlah pinjaman                       |
| `term_months`            | integer | Yes      | Jangka waktu pinjaman (bulan)         |
| `purpose`                | string  | Yes      | Tujuan pinjaman                       |
| `member_bank_account_id` | integer | Yes      | ID rekening bank anggota              |
| `collateral_file`        | file    | No       | File jaminan (PDF, JPG, PNG, max 5MB) |

#### Response Success (201)

```json
{
    "success": true,
    "message": "Pengajuan pinjaman berhasil dibuat",
    "data": {
        "id": 1,
        "loan_number": "LOAN20250110ABCD",
        "amount": 5000000,
        "term_months": 12,
        "monthly_payment": 433333.33,
        "total_payment": 5200000,
        "total_loan_amount": 5200000,
        "status": "pending",
        "application_date": "2025-01-10 10:30:00"
    }
}
```

#### Response Error (400)

```json
{
    "success": false,
    "message": "Jumlah pinjaman harus antara Rp 1.000.000 - Rp 50.000.000"
}
```

#### Response Error (422)

```json
{
    "success": false,
    "message": "Data tidak valid",
    "errors": {
        "loan_type_id": ["The loan type id field is required."],
        "amount": ["The amount field is required."]
    }
}
```

---

### 5. Update Loan Application

**PUT** `/api/loans/{id}`

Memperbarui pengajuan pinjaman (hanya untuk status pending).

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID pengajuan pinjaman

#### Request Body

```json
{
    "amount": 6000000,
    "term_months": 18,
    "purpose": "Modal usaha toko kelontong dan warung",
    "member_bank_account_id": 2,
    "collateral_file": "file_upload"
}
```

#### Field Descriptions

| Field                    | Type    | Required | Description                           |
| ------------------------ | ------- | -------- | ------------------------------------- |
| `amount`                 | number  | No       | Jumlah pinjaman                       |
| `term_months`            | integer | No       | Jangka waktu pinjaman (bulan)         |
| `purpose`                | string  | No       | Tujuan pinjaman                       |
| `member_bank_account_id` | integer | No       | ID rekening bank anggota              |
| `collateral_file`        | file    | No       | File jaminan (PDF, JPG, PNG, max 5MB) |

#### Response Success (200)

```json
{
    "success": true,
    "message": "Pengajuan pinjaman berhasil diperbarui",
    "data": {
        "id": 1,
        "loan_number": "LOAN20250110ABCD",
        "amount": 6000000,
        "term_months": 18,
        "monthly_payment": 400000,
        "total_payment": 7200000,
        "total_loan_amount": 7200000,
        "status": "pending",
        "updated_at": "2025-01-10 11:30:00"
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Pengajuan pinjaman tidak ditemukan atau tidak dapat diubah"
}
```

---

### 6. Cancel Loan Application

**PUT** `/api/loans/{id}/cancel`

Membatalkan pengajuan pinjaman (hanya untuk status pending).

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID pengajuan pinjaman

#### Response Success (200)

```json
{
    "success": true,
    "message": "Pengajuan pinjaman berhasil dibatalkan",
    "data": {
        "id": 1,
        "loan_number": "LOAN20250110ABCD",
        "status": "cancelled",
        "cancelled_at": "2025-01-10 12:30:00"
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Pengajuan pinjaman tidak ditemukan atau tidak dapat dibatalkan"
}
```

---

## Data Structure

### Loan Application Object

| Field                      | Type    | Description                                                                          |
| -------------------------- | ------- | ------------------------------------------------------------------------------------ |
| `id`                       | integer | ID unik pengajuan pinjaman                                                           |
| `loan_number`              | string  | Nomor pinjaman (format: LOAN{YYYYMMDD}{ABCD})                                        |
| `loan_type`                | object  | Informasi jenis pinjaman                                                             |
| `amount`                   | number  | Jumlah pinjaman                                                                      |
| `term_months`              | integer | Jangka waktu pinjaman (bulan)                                                        |
| `interest_rate`            | number  | Tingkat bunga (decimal, contoh: 0.02 = 2%) - disimpan sebagai persentase di database |
| `interest_rate_percentage` | number  | Tingkat bunga dalam persen (2)                                                       |
| `admin_fee`                | number  | Biaya administrasi                                                                   |
| `monthly_payment`          | number  | Pembayaran bulanan                                                                   |
| `total_payment`            | number  | Total pembayaran                                                                     |
| `total_loan_amount`        | number  | Total jumlah pinjaman                                                                |
| `purpose`                  | string  | Tujuan pinjaman                                                                      |
| `member_bank_account`      | object  | Informasi rekening bank anggota                                                      |
| `status`                   | string  | Status pengajuan                                                                     |
| `application_date`         | string  | Tanggal pengajuan (YYYY-MM-DD HH:mm:ss)                                              |
| `approved_at`              | string  | Tanggal disetujui (YYYY-MM-DD HH:mm:ss)                                              |
| `disbursed_at`             | string  | Tanggal pencairan (YYYY-MM-DD HH:mm:ss)                                              |
| `notes`                    | string  | Catatan dari admin                                                                   |

### Loan Schedule Object

| Field                | Type    | Description                              |
| -------------------- | ------- | ---------------------------------------- |
| `id`                 | integer | ID unik jadwal pembayaran                |
| `installment_number` | integer | Nomor angsuran                           |
| `due_date`           | string  | Tanggal jatuh tempo (YYYY-MM-DD)         |
| `principal_amount`   | number  | Jumlah pokok                             |
| `interest_amount`    | number  | Jumlah bunga                             |
| `total_amount`       | number  | Total pembayaran                         |
| `status`             | string  | Status pembayaran                        |
| `paid_at`            | string  | Tanggal pembayaran (YYYY-MM-DD HH:mm:ss) |

---

## Business Rules

### Loan Application Management

1. **Member Only**: Hanya anggota yang dapat membuat pengajuan pinjaman
2. **One Active Application**: Anggota hanya boleh memiliki satu pengajuan aktif (pending/approved)
3. **Amount Validation**: Jumlah pinjaman harus dalam range jenis pinjaman
4. **Term Limitation**: Jangka waktu maksimal 60 bulan
5. **Status Flow**: pending → approved → active → completed

### Status Flow

```
pending → approved → active → completed
   ↓         ↓
cancelled  rejected
```

### Loan Number Generation

-   **Format**: `LOAN{YYYYMMDD}{ABCD}`
-   **Example**: `LOAN20250110ABCD`
-   **Uniqueness**: Random 4-character suffix per loan

### File Upload

-   **Allowed Types**: PDF, JPG, JPEG, PNG
-   **Max Size**: 5MB
-   **Storage**: `storage/app/public/loan_collaterals/`
-   **Naming**: `collateral_{loan_number}_{timestamp}.{extension}`

---

## Use Cases

### 1. Create New Loan Application

```javascript
// Create loan application
const response = await fetch("/api/loans", {
    method: "POST",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
    body: JSON.stringify({
        loan_type_id: 1,
        amount: 5000000,
        term_months: 12,
        purpose: "Modal usaha toko kelontong",
        member_bank_account_id: 1,
    }),
});

const { data } = await response.json();
console.log(`Loan application created: ${data.loan_number}`);
```

### 2. Calculate Loan Estimate Before Application

```javascript
// Calculate loan estimate
const response = await fetch(
    "/api/loans/estimate?loan_type_id=1&amount=10000000&term_months=12",
    {
        headers: {
            Authorization: `Bearer ${userToken}`,
            "Content-Type": "application/json",
        },
    }
);

const { data } = await response.json();
const estimate = data.data;

console.log(
    `Monthly Payment: Rp ${estimate.loan_details.monthly_payment.toLocaleString()}`
);
console.log(
    `Total Payment: Rp ${estimate.loan_details.total_payment.toLocaleString()}`
);
console.log(
    `Amount Received: Rp ${estimate.loan_details.amount_received.toLocaleString()}`
);

// Display schedules
estimate.schedules.forEach((schedule) => {
    console.log(
        `Angsuran ${
            schedule.installment_number
        }: Rp ${schedule.total_amount.toLocaleString()} (Due: ${
            schedule.due_date
        })`
    );
});
```

### 3. Get Loan Application Status

```javascript
// Get loan application detail
const response = await fetch("/api/loans/1", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const loan = data.data;

console.log(`Status: ${loan.status}`);
console.log(`Monthly Payment: Rp ${loan.monthly_payment.toLocaleString()}`);
console.log(`Total Payment: Rp ${loan.total_payment.toLocaleString()}`);
```

### 4. Update Loan Application

```javascript
// Update loan application
const response = await fetch("/api/loans/1", {
    method: "PUT",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
    body: JSON.stringify({
        amount: 6000000,
        term_months: 18,
        purpose: "Modal usaha toko kelontong dan warung",
    }),
});

const { data } = await response.json();
console.log(`Loan application updated: ${data.loan_number}`);
```

### 5. Cancel Loan Application

```javascript
// Cancel loan application
const response = await fetch("/api/loans/1/cancel", {
    method: "PUT",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
console.log(`Loan application cancelled: ${data.loan_number}`);
```

---

## Error Handling

### Common Error Responses

#### 401 Unauthorized

```json
{
    "message": "Unauthenticated."
}
```

#### 404 Not Found

```json
{
    "success": false,
    "message": "Data anggota tidak ditemukan"
}
```

#### 422 Validation Error

```json
{
    "success": false,
    "message": "Data tidak valid",
    "errors": {
        "amount": ["The amount field is required."],
        "term_months": ["The term months must be between 1 and 60."]
    }
}
```

#### 500 Internal Server Error

```json
{
    "success": false,
    "message": "Gagal membuat pengajuan pinjaman",
    "error": "Database connection error"
}
```

---

## Notes

1. **Authentication Required**: Semua endpoint memerlukan valid token
2. **Member Only**: Hanya anggota yang dapat mengakses endpoint ini
3. **Status Restrictions**: Update dan cancel hanya untuk status pending
4. **File Upload**: Gunakan multipart/form-data untuk upload file
5. **Amount Validation**: Pastikan jumlah pinjaman dalam range yang diizinkan
6. **One Active Application**: Anggota hanya boleh memiliki satu pengajuan aktif
7. **Notifications**: Sistem notifikasi otomatis untuk admin dan member

---

## Notifications

### Admin Notifications

#### New Loan Application

-   **Trigger**: Saat anggota membuat pengajuan pinjaman baru
-   **Title**: "Pengajuan Pinjaman Baru"
-   **Icon**: `heroicon-o-document-text`
-   **Type**: Info
-   **Message**: "Anggota {nama} ({nomor_anggota}) mengajukan pinjaman {jenis_pinjaman} sebesar Rp {jumlah}"
-   **Actions**:
    -   **Lihat Pinjaman**: Membuka halaman detail pengajuan pinjaman dan menandai notifikasi sebagai sudah dibaca

### Member Notifications

#### Loan Approved

-   **Trigger**: Saat pengajuan pinjaman disetujui
-   **Title**: "Pinjaman Disetujui"
-   **Icon**: `heroicon-o-check-circle`
-   **Type**: Success
-   **Message**: "Pengajuan pinjaman {jenis_pinjaman} sebesar Rp {jumlah} dengan nomor {nomor_pinjaman} telah disetujui"

#### Loan Rejected

-   **Trigger**: Saat pengajuan pinjaman ditolak
-   **Title**: "Pinjaman Ditolak"
-   **Icon**: `heroicon-o-x-circle`
-   **Type**: Danger
-   **Message**: "Pengajuan pinjaman {jenis_pinjaman} sebesar Rp {jumlah} dengan nomor {nomor_pinjaman} telah ditolak"

#### Loan Disbursed

-   **Trigger**: Saat pinjaman dicairkan (status menjadi active)
-   **Title**: "Pinjaman Dicairkan"
-   **Icon**: `heroicon-o-banknotes`
-   **Type**: Success
-   **Message**: "Pinjaman {jenis_pinjaman} sebesar Rp {jumlah} telah dicairkan ke {bank} {nomor_rekening}"

#### Loan Cancelled

-   **Trigger**: Saat pengajuan pinjaman dibatalkan
-   **Title**: "Pinjaman Dibatalkan"
-   **Icon**: `heroicon-o-x-mark`
-   **Type**: Warning
-   **Message**: "Pengajuan pinjaman {jenis_pinjaman} sebesar Rp {jumlah} dengan nomor {nomor_pinjaman} telah dibatalkan"

#### Loan Completed

-   **Trigger**: Saat pinjaman lunas
-   **Title**: "Pinjaman Lunas"
-   **Icon**: `heroicon-o-check-badge`
-   **Type**: Success
-   **Message**: "Pinjaman {jenis_pinjaman} sebesar Rp {jumlah} dengan nomor {nomor_pinjaman} telah lunas"

#### Loan Defaulted

-   **Trigger**: Saat pinjaman dinyatakan macet
-   **Title**: "Pinjaman Macet"
-   **Icon**: `heroicon-o-exclamation-triangle`
-   **Type**: Danger
-   **Message**: "Pinjaman {jenis_pinjaman} sebesar Rp {jumlah} dengan nomor {nomor_pinjaman} telah dinyatakan macet"

---

## Integration with Other APIs

### Loan Types API

Jenis pinjaman digunakan dalam endpoint `POST /api/loans`:

```javascript
// Get available loan types first
const loanTypesResponse = await fetch("/api/loan-types?status=active");
const { data: loanTypesData } = await loanTypesResponse.json();

// Create loan application with loan type
const response = await fetch("/api/loans", {
    method: "POST",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
    body: JSON.stringify({
        loan_type_id: loanTypesData.loan_types[0].id,
        amount: 5000000,
        term_months: 12,
        // ... other fields
    }),
});
```

### Member Bank Accounts API

Rekening bank anggota digunakan dalam pengajuan pinjaman:

```javascript
// Get member bank accounts first
const bankAccountsResponse = await fetch("/api/member-bank-accounts");
const { data: bankAccountsData } = await bankAccountsResponse.json();

// Create loan application with bank account
const response = await fetch("/api/loans", {
    method: "POST",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
    body: JSON.stringify({
        member_bank_account_id: bankAccountsData.member_bank_accounts[0].id,
        // ... other fields
    }),
});
```
