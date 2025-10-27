# Loan Types API Documentation

## Overview

API untuk mengelola jenis pinjaman (loan types) yang tersedia di koperasi.

## Base URL

```
{{base_url}}/api/loan-types
```

## Authentication

Semua endpoint memerlukan authentication token:

```
Authorization: Bearer {user_token}
```

---

## Endpoints

### 1. Get Loan Types List

**GET** `/api/loan-types`

Mengambil daftar jenis pinjaman yang tersedia.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Query Parameters

-   `per_page` (integer, optional): Jumlah data per halaman (default: 15)
-   `status` (string, optional): Filter berdasarkan status (`active`, `inactive`, `all`)

#### Response Success (200)

```json
{
    "success": true,
    "message": "Daftar jenis pinjaman berhasil diambil",
    "data": {
        "loan_types": [
            {
                "id": 1,
                "name": "Pinjaman Modal Usaha",
                "code": "PMU",
                "min_amount": 1000000,
                "max_amount": 50000000,
                "interest_rate": 0.02,
                "interest_rate_percentage": 2,
                "admin_fee": 50000,
                "penalty_rate": 0.005,
                "penalty_rate_percentage": 0.5,
                "required_documents": ["KTP", "NPWP", "SIUP", "BPKB Kendaraan"],
                "description": "Pinjaman untuk modal usaha dengan bunga rendah",
                "is_active": true,
                "created_at": "2025-01-10 10:30:00",
                "updated_at": "2025-01-10 10:30:00"
            },
            {
                "id": 2,
                "name": "Pinjaman Konsumtif",
                "code": "PK",
                "min_amount": 500000,
                "max_amount": 10000000,
                "interest_rate": 0.025,
                "interest_rate_percentage": 2.5,
                "admin_fee": 25000,
                "penalty_rate": 0.01,
                "penalty_rate_percentage": 1,
                "required_documents": ["KTP", "Slip Gaji", "Rekening Koran"],
                "description": "Pinjaman untuk kebutuhan konsumtif",
                "is_active": true,
                "created_at": "2025-01-11 14:20:00",
                "updated_at": "2025-01-11 14:20:00"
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

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil daftar jenis pinjaman",
    "error": "Database connection error"
}
```

---

### 2. Get Loan Type Detail

**GET** `/api/loan-types/{id}`

Mengambil detail jenis pinjaman berdasarkan ID.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID jenis pinjaman

#### Response Success (200)

```json
{
    "success": true,
    "message": "Detail jenis pinjaman berhasil diambil",
    "data": {
        "id": 1,
        "name": "Pinjaman Modal Usaha",
        "code": "PMU",
        "min_amount": 1000000,
        "max_amount": 50000000,
        "interest_rate": 0.02,
        "interest_rate_percentage": 2,
        "admin_fee": 50000,
        "penalty_rate": 0.005,
        "penalty_rate_percentage": 0.5,
        "required_documents": ["KTP", "NPWP", "SIUP", "BPKB Kendaraan"],
        "description": "Pinjaman untuk modal usaha dengan bunga rendah",
        "is_active": true,
        "created_at": "2025-01-10 10:30:00",
        "updated_at": "2025-01-10 10:30:00"
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Jenis pinjaman tidak ditemukan"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil detail jenis pinjaman",
    "error": "Database connection error"
}
```

---

## Data Structure

### Loan Type Object

| Field                      | Type    | Description                                |
| -------------------------- | ------- | ------------------------------------------ |
| `id`                       | integer | ID unik jenis pinjaman                     |
| `name`                     | string  | Nama jenis pinjaman                        |
| `code`                     | string  | Kode jenis pinjaman                        |
| `min_amount`               | number  | Jumlah pinjaman minimum                    |
| `max_amount`               | number  | Jumlah pinjaman maksimum                   |
| `interest_rate`            | number  | Tingkat bunga (decimal, contoh: 0.02 = 2%) |
| `interest_rate_percentage` | number  | Tingkat bunga dalam persen (2.0)           |
| `admin_fee`                | number  | Biaya administrasi                         |
| `penalty_rate`             | number  | Tingkat denda keterlambatan (decimal)      |
| `penalty_rate_percentage`  | number  | Tingkat denda dalam persen                 |
| `required_documents`       | array   | Daftar dokumen yang diperlukan             |
| `description`              | string  | Deskripsi jenis pinjaman                   |
| `is_active`                | boolean | Status aktif jenis pinjaman                |
| `created_at`               | string  | Tanggal dibuat (YYYY-MM-DD HH:mm:ss)       |
| `updated_at`               | string  | Tanggal diperbarui (YYYY-MM-DD HH:mm:ss)   |

---

## Business Rules

### Loan Type Management

1. **Cooperative Specific**: Setiap koperasi memiliki jenis pinjaman sendiri
2. **Active Status**: Hanya jenis pinjaman aktif yang bisa digunakan untuk pengajuan
3. **Amount Range**: Jumlah pinjaman harus dalam range min_amount dan max_amount
4. **Interest Rate**: Bunga dihitung per bulan dalam bentuk decimal

### Interest Rate Calculation

-   **Decimal Format**: `0.02` = 2% per bulan
-   **Percentage Display**: `2.0` untuk display di UI
-   **Monthly Calculation**: Bunga dihitung per bulan

### Required Documents

-   **Array Format**: Daftar dokumen yang diperlukan untuk pengajuan
-   **Dynamic**: Setiap jenis pinjaman bisa memiliki dokumen berbeda
-   **Validation**: Dokumen harus lengkap untuk pengajuan

---

## Use Cases

### 1. Get All Active Loan Types

```javascript
// Get all active loan types
const response = await fetch("/api/loan-types?status=active", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const activeLoanTypes = data.loan_types;

// Display loan types
activeLoanTypes.forEach((loanType) => {
    console.log(
        `${loanType.name}: Rp ${loanType.min_amount} - Rp ${loanType.max_amount}`
    );
});
```

### 2. Get Loan Type Detail for Application

```javascript
// Get loan type detail for application form
const response = await fetch("/api/loan-types/1", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const loanType = data.data;

// Display loan type details
console.log(`Name: ${loanType.name}`);
console.log(`Interest Rate: ${loanType.interest_rate_percentage}% per month`);
console.log(`Admin Fee: Rp ${loanType.admin_fee}`);
console.log(`Required Documents: ${loanType.required_documents.join(", ")}`);
```

### 3. Filter Loan Types by Amount

```javascript
// Get loan types suitable for specific amount
const response = await fetch("/api/loan-types?status=active", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const loanTypes = data.loan_types;

// Filter by amount range
const requestedAmount = 5000000;
const suitableLoanTypes = loanTypes.filter(
    (loanType) =>
        requestedAmount >= loanType.min_amount &&
        requestedAmount <= loanType.max_amount
);

console.log(
    `Suitable loan types for Rp ${requestedAmount}:`,
    suitableLoanTypes
);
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

#### 500 Internal Server Error

```json
{
    "success": false,
    "message": "Gagal mengambil daftar jenis pinjaman",
    "error": "Database connection error"
}
```

---

## Notes

1. **Authentication Required**: Semua endpoint memerlukan valid token
2. **Member Only**: Hanya anggota yang dapat mengakses endpoint ini
3. **Cooperative Specific**: Data yang ditampilkan sesuai dengan koperasi anggota
4. **Active Filter**: Gunakan `status=active` untuk mendapatkan jenis pinjaman yang tersedia
5. **Amount Validation**: Pastikan jumlah pinjaman dalam range yang diizinkan
6. **Document Requirements**: Perhatikan dokumen yang diperlukan untuk setiap jenis pinjaman

---

## Integration with Other APIs

### Loan Applications API

Jenis pinjaman digunakan dalam endpoint `POST /api/loans`:

```javascript
// Create loan application
const response = await fetch("/api/loans", {
    method: "POST",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
    body: JSON.stringify({
        loan_type_id: 1, // ID from loan types API
        amount: 5000000,
        term_months: 12,
        // ... other fields
    }),
});
```

### Loan Calculator API

Jenis pinjaman digunakan untuk kalkulator pinjaman:

```javascript
// Calculate loan estimation
const response = await fetch("/api/loan-calculator", {
    method: "POST",
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
    body: JSON.stringify({
        loan_type_id: 1, // ID from loan types API
        amount: 5000000,
        term_months: 12,
    }),
});
```
