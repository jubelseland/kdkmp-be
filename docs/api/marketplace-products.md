# Marketplace Product APIs

## Overview

API endpoints untuk mengelola produk dalam marketplace cooperative.

## Authentication

Semua endpoint memerlukan authentication token:

```
Authorization: Bearer {user_token}
```

---

## Product Management

### 1. List Products

**GET** `/api/products`

Mendapatkan daftar produk dengan berbagai filter dan sorting options.

#### Query Parameters

| Parameter     | Type         | Required | Description                                                    |
| ------------- | ------------ | -------- | -------------------------------------------------------------- |
| `store_id`    | integer      | No       | Filter by store ID                                             |
| `category_id` | integer      | No       | Filter by category ID                                          |
| `type`        | string/array | No       | Filter by product type: `grocery`, `pharmacy`, `general`       |
| `is_featured` | boolean      | No       | Filter by featured products (`true`/`false`)                   |
| `in_stock`    | boolean      | No       | Filter by stock availability (default: `true`)                 |
| `search`      | string       | No       | Search by product name, SKU, or description                    |
| `sort_by`     | string       | No       | Sort by: `name` (default), `price_asc`, `price_desc`, `newest` |
| `min_price`   | decimal      | No       | Filter by minimum price                                        |
| `max_price`   | decimal      | No       | Filter by maximum price                                        |
| `per_page`    | integer      | No       | Items per page (default: 15)                                   |

#### Example Request

```
GET /api/products?type=grocery,pharmacy&is_featured=true&sort_by=price_asc&per_page=20
```

#### Response

```json
{
    "success": true,
    "message": "Daftar produk berhasil diambil",
    "data": {
        "products": [
            {
                "id": 1,
                "sku": "BER001",
                "name": "Beras Premium 5kg",
                "slug": "beras-premium-5kg",
                "description": "Beras premium kualitas terbaik untuk keluarga",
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
                "type": "grocery",
                "is_featured": true,
                "is_active": true,
                "store": {
                    "id": 1,
                    "name": "Toko Sembako Sejahtera",
                    "store_type": "grocery",
                    "slug": "toko-sembako-sejahtera"
                },
                "categories": [
                    {
                        "id": 1,
                        "name": "Beras & Padi",
                        "slug": "beras-padi",
                        "type": "grocery"
                    }
                ],
                "created_at": "2025-01-27 10:30:00"
            },
            {
                "id": 2,
                "sku": "OBT001",
                "name": "Paracetamol 500mg",
                "slug": "paracetamol-500mg",
                "description": "Obat pereda nyeri dan demam",
                "selling_price": 15000,
                "unit": "strip",
                "stock_quantity": 100,
                "weight": 0.1,
                "requires_prescription": false,
                "expiry_date": "2026-12-31",
                "images": [
                    "http://localhost:8000/storage/products/paracetamol-1.jpg"
                ],
                "type": "pharmacy",
                "is_featured": false,
                "is_active": true,
                "store": {
                    "id": 2,
                    "name": "Apotek Sehat",
                    "store_type": "pharmacy",
                    "slug": "apotek-sehat"
                },
                "categories": [
                    {
                        "id": 5,
                        "name": "Obat Bebas",
                        "slug": "obat-bebas",
                        "type": "pharmacy"
                    }
                ],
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

### 2. Product Detail

**GET** `/api/products/{id}`

Mendapatkan detail produk berdasarkan ID atau slug.

#### Path Parameters

| Parameter | Type   | Required | Description        |
| --------- | ------ | -------- | ------------------ |
| `id`      | string | Yes      | Product ID or slug |

#### Example Request

```
GET /api/products/1
GET /api/products/beras-premium-5kg
```

#### Response

```json
{
    "success": true,
    "message": "Detail produk berhasil diambil",
    "data": {
        "id": 1,
        "sku": "BER001",
        "name": "Beras Premium 5kg",
        "slug": "beras-premium-5kg",
        "description": "Beras premium kualitas terbaik untuk keluarga. Dipilih langsung dari petani terpercaya dengan standar kualitas tinggi.",
        "purchase_price": 65000,
        "selling_price": 75000,
        "unit": "pack",
        "stock_quantity": 50,
        "weight": 5.0,
        "requires_prescription": false,
        "expiry_date": null,
        "images": [
            "http://localhost:8000/storage/products/beras-1.jpg",
            "http://localhost:8000/storage/products/beras-2.jpg",
            "http://localhost:8000/storage/products/beras-3.jpg"
        ],
        "type": "grocery",
        "is_featured": true,
        "is_active": true,
        "store": {
            "id": 1,
            "name": "Toko Sembako Sejahtera",
            "slug": "toko-sembako-sejahtera",
            "store_type": "grocery",
            "description": "Toko sembako terlengkap dengan harga terjangkau",
            "logo": "http://localhost:8000/storage/stores/logo-1.png",
            "address": "Jl. Merdeka No. 123, Jakarta",
            "phone": "021-1234567"
        },
        "categories": [
            {
                "id": 1,
                "name": "Beras & Padi",
                "slug": "beras-padi",
                "type": "grocery",
                "description": "Produk beras dan padi berkualitas",
                "icon": "http://localhost:8000/storage/categories/rice-icon.png"
            }
        ],
        "created_at": "2025-01-27 10:30:00",
        "updated_at": "2025-01-27 10:30:00"
    }
}
```

---

## Error Responses

### 404 Not Found

```json
{
    "success": false,
    "message": "Produk tidak ditemukan"
}
```

### 404 Member Not Found

```json
{
    "success": false,
    "message": "Data anggota tidak ditemukan"
}
```

### 500 Internal Server Error

```json
{
    "success": false,
    "message": "Gagal mengambil daftar produk",
    "error": "Error message details"
}
```

---

## Integration Examples

### Mobile App Integration

#### Get Grocery Products Only

```javascript
const groceryProducts = await fetch(
    "/api/products?type=grocery&in_stock=true",
    {
        headers: {
            Authorization: `Bearer ${token}`,
        },
    }
);
```

#### Get Pharmacy Products Only

```javascript
const pharmacyProducts = await fetch(
    "/api/products?type=pharmacy&in_stock=true",
    {
        headers: {
            Authorization: `Bearer ${token}`,
        },
    }
);
```

#### Search Products

```javascript
const searchResults = await fetch(
    "/api/products?search=paracetamol&type=pharmacy",
    {
        headers: {
            Authorization: `Bearer ${token}`,
        },
    }
);
```

#### Filter by Store and Category

```javascript
const storeProducts = await fetch("/api/products?store_id=1&category_id=1", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});
```

#### Filter by Price Range

```javascript
const products = await fetch(
    "/api/products?min_price=10000&max_price=100000&sort_by=price_asc",
    {
        headers: {
            Authorization: `Bearer ${token}`,
        },
    }
);
```

#### Get Featured Products

```javascript
const featuredProducts = await fetch(
    "/api/products?is_featured=true&sort_by=newest",
    {
        headers: {
            Authorization: `Bearer ${token}`,
        },
    }
);
```

#### Get Product by Slug

```javascript
const product = await fetch("/api/products/beras-premium-5kg", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});
```

---

## Filter Combinations

### Advanced Filtering Examples

#### Grocery Products from Specific Store

```
GET /api/products?type=grocery&store_id=1&is_featured=true&in_stock=true&sort_by=price_asc
```

#### Pharmacy Products by Category with Price Range

```
GET /api/products?type=pharmacy&category_id=5&min_price=10000&max_price=50000&in_stock=true
```

#### Search with Multiple Filters

```
GET /api/products?search=beras&type=grocery&store_id=1&category_id=1&sort_by=price_desc&per_page=20
```

---

## Notes

1. **Product Type**: Products can be filtered by `type` which corresponds to store types (`grocery`, `pharmacy`, `general`).

2. **Stock Availability**: When `in_stock=true`, only products with `stock_quantity > 0` are returned.

3. **Search**: The search parameter searches in `name`, `sku`, and `description` fields.

4. **Sorting**:

    - `name` (default): Sorts by featured status first, then alphabetically by name
    - `price_asc`: Sorts by selling price ascending
    - `price_desc`: Sorts by selling price descending
    - `newest`: Sorts by creation date descending

5. **Product Detail**: The endpoint accepts both numeric ID and slug for flexibility.

6. **Images**: Product images are returned as full URLs using the `asset()` helper.

7. **Categories**: Products can belong to multiple categories, returned as an array.
