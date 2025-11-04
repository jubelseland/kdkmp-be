# Marketplace Store APIs

## Overview

API endpoints untuk mengelola toko dalam marketplace cooperative.

## Authentication

Semua endpoint memerlukan authentication token:

```
Authorization: Bearer {user_token}
```

---

## Store Management

### 1. List Stores

**GET** `/api/stores`

Mendapatkan daftar toko dengan filter berdasarkan jenis toko.

#### Query Parameters

| Parameter   | Type         | Required | Description                                            |
| ----------- | ------------ | -------- | ------------------------------------------------------ |
| `type`      | string/array | No       | Filter by store type: `grocery`, `pharmacy`, `general` |
| `is_active` | boolean      | No       | Filter by active status (default: true)                |
| `per_page`  | integer      | No       | Items per page (default: 15)                           |

#### Example Request

```
GET /api/stores?type=grocery,pharmacy&per_page=20
```

#### Response

```json
{
    "success": true,
    "message": "Daftar toko berhasil diambil",
    "data": {
        "stores": [
            {
                "id": 1,
                "name": "Toko Sembako Sejahtera",
                "slug": "toko-sembako-sejahtera",
                "store_type": "grocery",
                "description": "Toko sembako terlengkap dengan harga terjangkau",
                "logo": "http://localhost:8000/storage/stores/logo-1.png",
                "address": "Jl. Merdeka No. 123, Jakarta",
                "phone": "021-1234567",
                "operating_hours": {
                    "monday": "08:00-17:00",
                    "tuesday": "08:00-17:00",
                    "wednesday": "08:00-17:00",
                    "thursday": "08:00-17:00",
                    "friday": "08:00-17:00",
                    "saturday": "08:00-15:00",
                    "sunday": "closed"
                },
                "is_active": true,
                "display_order": 1,
                "created_at": "2025-01-27 10:30:00"
            },
            {
                "id": 2,
                "name": "Apotek Sehat",
                "slug": "apotek-sehat",
                "store_type": "pharmacy",
                "description": "Apotek dengan obat-obatan lengkap",
                "logo": "http://localhost:8000/storage/stores/logo-2.png",
                "address": "Jl. Kesehatan No. 456, Jakarta",
                "phone": "021-7654321",
                "operating_hours": {
                    "monday": "24 hours",
                    "tuesday": "24 hours",
                    "wednesday": "24 hours",
                    "thursday": "24 hours",
                    "friday": "24 hours",
                    "saturday": "24 hours",
                    "sunday": "24 hours"
                },
                "is_active": true,
                "display_order": 2,
                "created_at": "2025-01-27 11:00:00"
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 20,
            "total": 2,
            "from": 1,
            "to": 2
        }
    }
}
```

---

### 2. Store Detail

**GET** `/api/stores/{id}`

Mendapatkan detail toko berdasarkan ID.

#### Path Parameters

| Parameter | Type    | Required | Description |
| --------- | ------- | -------- | ----------- |
| `id`      | integer | Yes      | Store ID    |

#### Example Request

```
GET /api/stores/1
```

#### Response

```json
{
    "success": true,
    "message": "Detail toko berhasil diambil",
    "data": {
        "id": 1,
        "name": "Toko Sembako Sejahtera",
        "slug": "toko-sembako-sejahtera",
        "store_type": "grocery",
        "description": "Toko sembako terlengkap dengan harga terjangkau",
        "logo": "http://localhost:8000/storage/stores/logo-1.png",
        "address": "Jl. Merdeka No. 123, Jakarta",
        "phone": "021-1234567",
        "operating_hours": {
            "monday": "08:00-17:00",
            "tuesday": "08:00-17:00",
            "wednesday": "08:00-17:00",
            "thursday": "08:00-17:00",
            "friday": "08:00-17:00",
            "saturday": "08:00-15:00",
            "sunday": "closed"
        },
        "is_active": true,
        "display_order": 1,
        "created_at": "2025-01-27 10:30:00",
        "updated_at": "2025-01-27 10:30:00"
    }
}
```

---

### 3. Products by Store

**GET** `/api/stores/{id}/products`

Mendapatkan daftar produk berdasarkan toko.

#### Path Parameters

| Parameter | Type    | Required | Description |
| --------- | ------- | -------- | ----------- |
| `id`      | integer | Yes      | Store ID    |

#### Query Parameters

| Parameter     | Type    | Required | Description                                  |
| ------------- | ------- | -------- | -------------------------------------------- |
| `is_featured` | boolean | No       | Filter by featured products                  |
| `is_active`   | boolean | No       | Filter by active status (default: true)      |
| `in_stock`    | boolean | No       | Filter by stock availability (default: true) |
| `per_page`    | integer | No       | Items per page (default: 15)                 |

#### Example Request

```
GET /api/stores/1/products?is_featured=true&per_page=10
```

#### Response

```json
{
    "success": true,
    "message": "Daftar produk toko berhasil diambil",
    "data": {
        "store": {
            "id": 1,
            "name": "Toko Sembako Sejahtera",
            "store_type": "grocery"
        },
        "products": [
            {
                "id": 1,
                "sku": "BER001",
                "name": "Beras Premium 5kg",
                "slug": "beras-premium-5kg",
                "description": "Beras premium kualitas terbaik",
                "selling_price": 75000,
                "unit": "pack",
                "stock_quantity": 50,
                "weight": 5.0,
                "requires_prescription": false,
                "expiry_date": null,
                "images": [
                    "http://localhost:8000/storage/products/beras-1.jpg",
                    "http://localhost:8000/storage/products/beras-2.jpg"
                ],
                "is_featured": true,
                "is_active": true,
                "categories": [
                    {
                        "id": 1,
                        "name": "Beras & Padi",
                        "slug": "beras-padi"
                    }
                ],
                "created_at": "2025-01-27 10:30:00"
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 10,
            "total": 1,
            "from": 1,
            "to": 1
        }
    }
}
```

---

### 4. Available Store Types

**GET** `/api/stores/types`

Mendapatkan daftar jenis toko yang tersedia.

#### Example Request

```
GET /api/stores/types
```

#### Response

```json
{
    "success": true,
    "message": "Jenis toko berhasil diambil",
    "data": {
        "store_types": [
            {
                "value": "grocery",
                "label": "Toko Sembako"
            },
            {
                "value": "pharmacy",
                "label": "Apotek"
            },
            {
                "value": "general",
                "label": "Toko Umum"
            }
        ]
    }
}
```

---

## Error Responses

### 404 Not Found

```json
{
    "success": false,
    "message": "Toko tidak ditemukan"
}
```

### 500 Internal Server Error

```json
{
    "success": false,
    "message": "Gagal mengambil daftar toko",
    "error": "Error message details"
}
```

---

## Integration Examples

### Mobile App Integration

```javascript
// Get grocery stores only
const groceryStores = await fetch("/api/stores?type=grocery", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});

// Get pharmacy stores only
const pharmacyStores = await fetch("/api/stores?type=pharmacy", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});

// Get all store types
const allStores = await fetch("/api/stores?type=grocery,pharmacy", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});
```

### Store Type Filtering

```javascript
// Filter by multiple store types
const stores = await fetch("/api/stores?type=grocery,pharmacy&is_active=true", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});
```
