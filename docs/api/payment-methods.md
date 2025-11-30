# Payment Methods API Documentation

## Overview

API untuk mengambil daftar metode pembayaran yang tersedia di koperasi.

## Base URL

```
{{base_url}}/api/payment-methods
```

## Authentication

Semua endpoint memerlukan authentication token:

```
Authorization: Bearer {user_token}
```

---

## Endpoints

### 1. Get Payment Methods List

**GET** `/api/payment-methods`

Mengambil daftar semua metode pembayaran yang aktif.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Response Success (200)

```json
{
    "success": true,
    "message": "Daftar metode pembayaran berhasil diambil",
    "data": {
        "payment_methods": [
            {
                "id": 1,
                "name": "Transfer Bank BCA",
                "type": "bank_transfer",
                "description": "Transfer ke rekening BCA koperasi",
                "account_details": {
                    "bank_name": "Bank Central Asia",
                    "account_number": "1234567890",
                    "account_name": "Koperasi Sejahtera Bersama",
                    "branch": "Cabang Jakarta Pusat"
                },
                "requires_proof": true,
                "icon": "bank-bca.svg",
                "allowed_transaction_types": ["simpanan", "marketplace", "pos"]
            },
            {
                "id": 2,
                "name": "QRIS",
                "type": "qris",
                "description": "Pembayaran menggunakan QRIS",
                "account_details": {
                    "qr_code": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAA...",
                    "merchant_name": "Koperasi Sejahtera Bersama"
                },
                "requires_proof": false,
                "icon": "qris.svg",
                "allowed_transaction_types": [
                    "simpanan",
                    "marketplace",
                    "pos",
                    "pinjaman"
                ]
            },
            {
                "id": 3,
                "name": "Cash",
                "type": "cash",
                "description": "Pembayaran tunai di kantor koperasi",
                "account_details": null,
                "requires_proof": false,
                "icon": "cash.svg",
                "allowed_transaction_types": null
            }
        ],
        "total": 3
    }
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil daftar metode pembayaran",
    "error": "Database connection error"
}
```

---

### 2. Get Payment Method Detail

**GET** `/api/payment-methods/{id}`

Mengambil detail metode pembayaran berdasarkan ID.

#### Headers

```
Authorization: Bearer {user_token}
Content-Type: application/json
```

#### Path Parameters

-   `id` (integer, required): ID metode pembayaran

#### Response Success (200)

```json
{
    "success": true,
    "message": "Detail metode pembayaran berhasil diambil",
    "data": {
        "id": 1,
        "name": "Transfer Bank BCA",
        "type": "bank_transfer",
        "description": "Transfer ke rekening BCA koperasi",
        "account_details": {
            "bank_name": "Bank Central Asia",
            "account_number": "1234567890",
            "account_name": "Koperasi Sejahtera Bersama",
            "branch": "Cabang Jakarta Pusat"
        },
        "requires_proof": true,
        "icon": "bank-bca.svg",
        "allowed_transaction_types": ["simpanan", "marketplace", "pos"]
    }
}
```

#### Response Error (404)

```json
{
    "success": false,
    "message": "Metode pembayaran tidak ditemukan"
}
```

#### Response Error (500)

```json
{
    "success": false,
    "message": "Gagal mengambil detail metode pembayaran",
    "error": "Database connection error"
}
```

---

## Data Structure

### Payment Method Object

| Field                       | Type        | Description                                                                                                                                                                                         |
| --------------------------- | ----------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `id`                        | integer     | ID unik metode pembayaran                                                                                                                                                                           |
| `name`                      | string      | Nama metode pembayaran                                                                                                                                                                              |
| `type`                      | string      | Jenis pembayaran (`cash`, `bank_transfer`, `qris`, `ewallet`, `other`)                                                                                                                              |
| `description`               | string      | Deskripsi metode pembayaran                                                                                                                                                                         |
| `account_details`           | object/null | Detail akun pembayaran (bank, e-wallet, dll)                                                                                                                                                        |
| `requires_proof`            | boolean     | Apakah perlu upload bukti pembayaran                                                                                                                                                                |
| `icon`                      | string/null | Nama file icon metode pembayaran                                                                                                                                                                    |
| `allowed_transaction_types` | array/null  | Array jenis transaksi yang diizinkan (`simpanan`, `pinjaman`, `pos`, `marketplace`, `tabungan_haji`, `tabungan_umrah`, `tabungan_kurban`). Jika `null`, dapat digunakan untuk semua jenis transaksi |

### Account Details Structure

Struktur `account_details` bervariasi berdasarkan `type`:

#### Bank Transfer (`bank_transfer`)

```json
{
    "bank_name": "Bank Central Asia",
    "account_number": "1234567890",
    "account_name": "Koperasi Sejahtera Bersama",
    "branch": "Cabang Jakarta Pusat"
}
```

#### QRIS (`qris`)

```json
{
    "qr_code": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAA...",
    "merchant_name": "Koperasi Sejahtera Bersama"
}
```

#### E-Wallet (`ewallet`)

```json
{
    "wallet_name": "GoPay",
    "account_number": "081234567890",
    "account_name": "Koperasi Sejahtera Bersama"
}
```

#### Cash (`cash`)

```json
null
```

---

## Payment Method Types

| Type            | Description      | Requires Proof | Account Details |
| --------------- | ---------------- | -------------- | --------------- |
| `cash`          | Pembayaran tunai | false          | null            |
| `bank_transfer` | Transfer bank    | true           | Bank details    |
| `qris`          | QRIS             | false          | QR code         |
| `ewallet`       | E-wallet         | true           | Wallet details  |
| `other`         | Metode lain      | depends        | Custom details  |

---

## Use Cases

### 1. Mobile App Payment Selection

```javascript
// Get payment methods for transaction form
const response = await fetch("/api/payment-methods", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const paymentMethods = data.payment_methods;

// Display in payment method selector
paymentMethods.forEach((method) => {
    console.log(`${method.name} - ${method.description}`);
});
```

### 2. Payment Form with Account Details

```javascript
// Get specific payment method details
const response = await fetch("/api/payment-methods/1", {
    headers: {
        Authorization: `Bearer ${userToken}`,
        "Content-Type": "application/json",
    },
});

const { data } = await response.json();
const method = data;

// Show account details for bank transfer
if (method.type === "bank_transfer") {
    console.log(`Transfer ke: ${method.account_details.account_name}`);
    console.log(`No. Rekening: ${method.account_details.account_number}`);
    console.log(`Bank: ${method.account_details.bank_name}`);
}
```

### 3. Conditional Proof Upload

```javascript
// Check if proof upload is required
if (method.requires_proof) {
    // Show file upload field
    showProofUploadField();
} else {
    // Hide file upload field
    hideProofUploadField();
}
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

#### 500 Internal Server Error

```json
{
    "success": false,
    "message": "Gagal mengambil daftar metode pembayaran",
    "error": "Database connection error"
}
```

---

## Notes

1. **Authentication Required**: Semua endpoint memerlukan valid token
2. **Active Only**: Hanya menampilkan metode pembayaran yang aktif (`is_active = true`)
3. **Ordered Display**: Data diurutkan berdasarkan `name` (alphabetical)
4. **Account Details**: Struktur `account_details` bervariasi berdasarkan `type`
5. **Proof Requirement**: Field `requires_proof` menentukan apakah perlu upload bukti
6. **Icon Support**: Field `icon` berisi nama file icon untuk tampilan UI

---

## Integration with Other APIs

### Savings Deposit API

Payment methods digunakan dalam endpoint `POST /api/savings/deposit`:

```json
{
    "saving_account_id": 1,
    "amount": 100000,
    "payment_method_id": 1,
    "proof_of_payment": "file_upload"
}
```

### Obligation Payment API

Payment methods digunakan dalam endpoint `POST /api/savings/obligations/pay`:

```json
{
    "obligation_ids": [1, 2],
    "amount": 40000,
    "payment_method_id": 2,
    "proof_of_payment": "file_upload"
}
```
