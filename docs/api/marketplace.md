# Marketplace APIs

## Overview

API endpoints lengkap untuk mengelola marketplace cooperative yang menggabungkan fitur sembako (grocery) dan apotek (pharmacy) dalam satu backend.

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

## Category Management

### 1. List Categories

**GET** `/api/categories`

Mendapatkan daftar kategori produk dengan filter berdasarkan jenis kategori dan parent/children.

#### Query Parameters

| Parameter          | Type         | Required | Description                                                                      |
| ------------------ | ------------ | -------- | -------------------------------------------------------------------------------- |
| `type`             | string/array | No       | Filter by category type: `grocery`, `pharmacy`, `general`                        |
| `parent_id`        | integer/null | No       | Filter by parent category: `null` untuk root categories, atau ID parent tertentu |
| `include_children` | boolean      | No       | Include children categories dalam response (default: `false`)                    |

#### Example Request

```
GET /api/categories?type=grocery,pharmacy&parent_id=null&include_children=true
```

#### Response

```json
{
    "success": true,
    "message": "Daftar kategori produk berhasil diambil",
    "data": {
        "categories": [
            {
                "id": 1,
                "name": "Beras & Padi",
                "slug": "beras-padi",
                "description": "Produk beras dan padi berkualitas",
                "icon": "http://localhost:8000/storage/categories/rice-icon.png",
                "type": "grocery",
                "is_active": true,
                "display_order": 1,
                "parent_id": null,
                "children_count": 3
            },
            {
                "id": 2,
                "name": "Minyak & Gula",
                "slug": "minyak-gula",
                "description": "Minyak goreng dan gula",
                "icon": "http://localhost:8000/storage/categories/oil-icon.png",
                "type": "grocery",
                "is_active": true,
                "display_order": 2,
                "parent_id": null,
                "children_count": 2
            },
            {
                "id": 5,
                "name": "Obat Bebas",
                "slug": "obat-bebas",
                "description": "Obat-obatan yang bisa dibeli tanpa resep",
                "icon": "http://localhost:8000/storage/categories/otc-icon.png",
                "type": "pharmacy",
                "is_active": true,
                "display_order": 1,
                "parent_id": null,
                "children_count": 5
            }
        ]
    }
}
```

#### Response dengan `include_children=true`

```json
{
    "success": true,
    "message": "Daftar kategori produk berhasil diambil",
    "data": {
        "categories": [
            {
                "id": 1,
                "name": "Beras & Padi",
                "slug": "beras-padi",
                "description": "Produk beras dan padi berkualitas",
                "icon": "http://localhost:8000/storage/categories/rice-icon.png",
                "type": "grocery",
                "is_active": true,
                "display_order": 1,
                "parent_id": null,
                "children": [
                    {
                        "id": 10,
                        "name": "Beras Premium",
                        "slug": "beras-premium",
                        "description": "Beras dengan kualitas premium",
                        "icon": null,
                        "type": "grocery",
                        "display_order": 1
                    },
                    {
                        "id": 11,
                        "name": "Beras Medium",
                        "slug": "beras-medium",
                        "description": "Beras dengan kualitas menengah",
                        "icon": null,
                        "type": "grocery",
                        "display_order": 2
                    }
                ]
            }
        ]
    }
}
```

---

### 2. Category Detail

**GET** `/api/categories/{id}`

Mendapatkan detail kategori produk berdasarkan ID atau slug.

#### Path Parameters

| Parameter | Type   | Required | Description         |
| --------- | ------ | -------- | ------------------- |
| `id`      | string | Yes      | Category ID or slug |

#### Example Request

```
GET /api/categories/1
GET /api/categories/beras-padi
```

#### Response

```json
{
    "success": true,
    "message": "Detail kategori produk berhasil diambil",
    "data": {
        "id": 1,
        "name": "Beras & Padi",
        "slug": "beras-padi",
        "description": "Produk beras dan padi berkualitas. Dipilih langsung dari petani terpercaya dengan standar kualitas tinggi.",
        "icon": "http://localhost:8000/storage/categories/rice-icon.png",
        "type": "grocery",
        "is_active": true,
        "display_order": 1,
        "parent_id": null,
        "parent": null,
        "children": [
            {
                "id": 10,
                "name": "Beras Premium",
                "slug": "beras-premium",
                "description": "Beras dengan kualitas premium",
                "icon": null,
                "type": "grocery",
                "display_order": 1
            },
            {
                "id": 11,
                "name": "Beras Medium",
                "slug": "beras-medium",
                "description": "Beras dengan kualitas menengah",
                "icon": null,
                "type": "grocery",
                "display_order": 2
            }
        ],
        "children_count": 2,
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
    "message": "Toko tidak ditemukan"
}
```

```json
{
    "success": false,
    "message": "Produk tidak ditemukan"
}
```

```json
{
    "success": false,
    "message": "Kategori produk tidak ditemukan"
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
    "message": "Gagal mengambil data",
    "error": "Error message details"
}
```

---

## Integration Examples

### Store APIs

#### Get Grocery Stores Only

```javascript
const groceryStores = await fetch("/api/stores?type=grocery", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});
```

#### Get Pharmacy Stores Only

```javascript
const pharmacyStores = await fetch("/api/stores?type=pharmacy", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});
```

#### Get Products by Store

```javascript
const storeProducts = await fetch("/api/stores/1/products", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});
```

---

### Product APIs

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

---

### Category APIs

#### Get Grocery Categories Only

```javascript
const groceryCategories = await fetch("/api/categories?type=grocery", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});
```

#### Get Pharmacy Categories Only

```javascript
const pharmacyCategories = await fetch("/api/categories?type=pharmacy", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});
```

#### Get Root Categories (Parent Categories)

```javascript
const rootCategories = await fetch("/api/categories?parent_id=null", {
    headers: {
        Authorization: `Bearer ${token}`,
    },
});
```

#### Get Categories with Children

```javascript
const categoriesWithChildren = await fetch(
    "/api/categories?include_children=true",
    {
        headers: {
            Authorization: `Bearer ${token}`,
        },
    }
);
```

---

## Notes

### Store APIs

1. **Store Type**: Stores can be filtered by `type` (`grocery`, `pharmacy`, `general`).
2. **Products by Store**: Use `/api/stores/{id}/products` or `/api/products?store_id={id}`.

### Product APIs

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
8. **Active Only**: Only active products (`is_active = true`) are returned in all endpoints.

### Category APIs

1. **Category Type**: Categories can be filtered by `type` which corresponds to store types (`grocery`, `pharmacy`, `general`).
2. **Parent-Child Relationship**: Categories support hierarchical structure with parent and children relationships.
3. **Root Categories**: Use `parent_id=null` to get only root/parent categories.
4. **Children Inclusion**: Set `include_children=true` to include children categories in the list response, or use the detail endpoint which always includes children.
5. **Category Detail**: The endpoint accepts both numeric ID and slug for flexibility.
6. **Icons**: Category icons are returned as full URLs using the `asset()` helper.
7. **Active Only**: Only active categories (`is_active = true`) are returned in all endpoints.
8. **Display Order**: Categories are sorted by `display_order` first, then alphabetically by `name`.
9. **Products by Category**: To get products in a category, use the Product API with `category_id` filter:
    ```
    GET /api/products?category_id=1
    ```

---

## Cart Management

### 1. Get Cart Items

**GET** `/api/cart`

Mendapatkan semua item dalam keranjang, dikelompokkan berdasarkan toko. Satu cart dapat menampung produk sembako (grocery) dan apotek (pharmacy) sekaligus. Anda dapat memfilter berdasarkan tipe produk untuk memisahkan cart sembako dan apotek di frontend.

#### Query Parameters

| Parameter | Type         | Required | Description                                              |
| --------- | ------------ | -------- | -------------------------------------------------------- |
| `type`    | string/array | No       | Filter by product type: `grocery`, `pharmacy`, `general` |

#### Example Request

```
GET /api/cart
GET /api/cart?type=grocery   # Hanya cart sembako
GET /api/cart?type=pharmacy  # Hanya cart apotek
```

#### Response

```json
{
    "success": true,
    "message": "Keranjang berhasil diambil",
    "data": {
        "cart": [
            {
                "store": {
                    "id": 1,
                    "name": "Toko Sembako Sejahtera",
                    "slug": "toko-sembako-sejahtera",
                    "store_type": "grocery",
                    "logo": "http://localhost:8000/storage/stores/logo-1.png"
                },
                "items": [
                    {
                        "id": 1,
                        "product": {
                            "id": 1,
                            "sku": "BER001",
                            "name": "Beras Premium 5kg",
                            "slug": "beras-premium-5kg",
                            "selling_price": 75000,
                            "unit": "pack",
                            "stock_quantity": 50,
                            "type": "grocery",
                            "images": [
                                "http://localhost:8000/storage/products/beras-1.jpg"
                            ],
                            "is_active": true
                        },
                        "quantity": 2,
                        "unit_price": 75000,
                        "total_price": 150000,
                        "is_available": true,
                        "max_quantity": 50,
                        "created_at": "2025-01-27 10:30:00"
                    }
                ],
                "store_total": 150000
            },
            {
                "store": {
                    "id": 2,
                    "name": "Apotek Sehat",
                    "slug": "apotek-sehat",
                    "store_type": "pharmacy",
                    "logo": "http://localhost:8000/storage/stores/logo-2.png"
                },
                "items": [
                    {
                        "id": 2,
                        "product": {
                            "id": 2,
                            "sku": "OBT001",
                            "name": "Paracetamol 500mg",
                            "slug": "paracetamol-500mg",
                            "selling_price": 15000,
                            "unit": "strip",
                            "stock_quantity": 100,
                            "type": "pharmacy",
                            "images": [
                                "http://localhost:8000/storage/products/paracetamol-1.jpg"
                            ],
                            "is_active": true
                        },
                        "quantity": 3,
                        "unit_price": 15000,
                        "total_price": 45000,
                        "is_available": true,
                        "max_quantity": 100,
                        "created_at": "2025-01-27 11:00:00"
                    }
                ],
                "store_total": 45000
            }
        ],
        "summary": {
            "total_items": 5,
            "total_amount": 195000,
            "total_stores": 2
        }
    }
}
```

---

### 2. Add Item to Cart

**POST** `/api/cart`

Menambahkan produk ke keranjang. Jika produk sudah ada di keranjang, quantity akan ditambahkan.

#### Request Body

| Parameter    | Type    | Required | Description       |
| ------------ | ------- | -------- | ----------------- |
| `product_id` | integer | Yes      | Product ID        |
| `quantity`   | integer | Yes      | Quantity (min: 1) |

#### Example Request

```json
{
    "product_id": 1,
    "quantity": 2
}
```

#### Response

```json
{
    "success": true,
    "message": "Produk berhasil ditambahkan ke keranjang",
    "data": {
        "cart_item": {
            "id": 1,
            "product": {
                "id": 1,
                "name": "Beras Premium 5kg",
                "selling_price": 75000
            },
            "quantity": 2,
            "total_price": 150000
        }
    }
}
```

---

### 3. Update Cart Item Quantity

**PUT** `/api/cart/{id}`

Mengupdate jumlah produk dalam keranjang.

#### Path Parameters

| Parameter | Type    | Required | Description  |
| --------- | ------- | -------- | ------------ |
| `id`      | integer | Yes      | Cart Item ID |

#### Request Body

| Parameter  | Type    | Required | Description           |
| ---------- | ------- | -------- | --------------------- |
| `quantity` | integer | Yes      | New quantity (min: 1) |

#### Example Request

```json
{
    "quantity": 5
}
```

#### Response

```json
{
    "success": true,
    "message": "Jumlah item berhasil diupdate",
    "data": {
        "cart_item": {
            "id": 1,
            "product": {
                "id": 1,
                "name": "Beras Premium 5kg",
                "selling_price": 75000
            },
            "quantity": 5,
            "total_price": 375000
        }
    }
}
```

---

### 4. Remove Item from Cart

**DELETE** `/api/cart/{id}`

Menghapus item dari keranjang.

#### Path Parameters

| Parameter | Type    | Required | Description  |
| --------- | ------- | -------- | ------------ |
| `id`      | integer | Yes      | Cart Item ID |

#### Example Request

```
DELETE /api/cart/1
```

#### Response

```json
{
    "success": true,
    "message": "Item berhasil dihapus dari keranjang"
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

```json
{
    "success": false,
    "message": "Produk tidak ditemukan"
}
```

```json
{
    "success": false,
    "message": "Kategori produk tidak ditemukan"
}
```

```json
{
    "success": false,
    "message": "Item keranjang tidak ditemukan"
}
```

### 404 Member Not Found

```json
{
    "success": false,
    "message": "Data anggota tidak ditemukan"
}
```

### 422 Validation Error

```json
{
    "success": false,
    "message": "Stok produk tidak mencukupi. Stok tersedia: 10",
    "errors": {
        "quantity": ["The quantity field is required."]
    }
}
```

### 500 Internal Server Error

```json
{
    "success": false,
    "message": "Gagal mengambil data",
    "error": "Error message details"
}
```

---

## Notes

### Store APIs

1. **Store Type**: Stores can be filtered by `type` (`grocery`, `pharmacy`, `general`).
2. **Products by Store**: Use `/api/stores/{id}/products` or `/api/products?store_id={id}`.

### Product APIs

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
8. **Active Only**: Only active products (`is_active = true`) are returned in all endpoints.

### Category APIs

1. **Category Type**: Categories can be filtered by `type` which corresponds to store types (`grocery`, `pharmacy`, `general`).
2. **Parent-Child Relationship**: Categories support hierarchical structure with parent and children relationships.
3. **Root Categories**: Use `parent_id=null` to get only root/parent categories.
4. **Children Inclusion**: Set `include_children=true` to include children categories in the list response, or use the detail endpoint which always includes children.
5. **Category Detail**: The endpoint accepts both numeric ID and slug for flexibility.
6. **Icons**: Category icons are returned as full URLs using the `asset()` helper.
7. **Active Only**: Only active categories (`is_active = true`) are returned in all endpoints.
8. **Display Order**: Categories are sorted by `display_order` first, then alphabetically by `name`.
9. **Products by Category**: To get products in a category, use the Product API with `category_id` filter:
    ```
    GET /api/products?category_id=1
    ```

### Cart APIs

1. **Unified Cart**: Cart supports multiple stores in one cart, grouped by store in the response.
2. **Multi-Type Products**: One cart can hold both grocery (sembako) and pharmacy (apotek) products simultaneously. Use the `type` query parameter to filter by product type if needed.
3. **Type Filtering**: Filter cart items by product type using `?type=grocery` or `?type=pharmacy` query parameter. This is useful for separating grocery and pharmacy carts in the frontend.
4. **Product Type Field**: Each product in cart response includes a `type` field (`grocery`, `pharmacy`, or `general`) for easy frontend filtering.
5. **Auto Merge**: Adding the same product again will increase the quantity instead of creating duplicate items.
6. **Stock Validation**: Cart validates stock availability when adding or updating items.
7. **Availability Check**: Cart items include `is_available` flag to indicate if product is still active and in stock.
8. **Max Quantity**: Cart items include `max_quantity` which reflects current stock availability.
9. **Soft Delete**: Removed items use soft delete, allowing restoration if the same product is added again.

### Checkout APIs

1. **Cart to Order**: Checkout mengkonversi item dalam keranjang menjadi pesanan.
2. **Type Filtering**: Gunakan parameter `type` untuk checkout hanya produk sembako (`grocery`) atau apotek (`pharmacy`). Memungkinkan checkout terpisah untuk cart sembako dan apotek.
3. **Selective Cart Clearing**: Hanya cart items yang di-checkout yang akan dihapus. Cart items dengan type berbeda tetap tersimpan di keranjang.
4. **Stock Management**: Stok produk otomatis dikurangi saat checkout berhasil.
5. **Prescription Validation**: Untuk produk farmasi yang memerlukan resep, file resep wajib diupload.
6. **Transfer Proof**: File bukti transfer dapat diupload langsung saat checkout (opsional).
7. **Delivery Address**: Alamat pengiriman wajib jika `delivery_type` = `delivery`.
8. **Pickup Orders**: Untuk `delivery_type` = `pickup`, tidak perlu alamat pengiriman.
9. **Order Number**: Nomor pesanan otomatis dibuat dengan format `ORD-YYYYMMDD-XXXX`.
10. **Multiple Stores**: Satu pesanan dapat berisi produk dari multiple stores, dikelompokkan dalam response.
11. **Transaction Safety**: Semua operasi dilakukan dalam database transaction untuk memastikan konsistensi data.
12. **Fee Calculation**: Total amount = subtotal + delivery_fee + admin_fee - discount.

### Order Management APIs

1. **Order List**: Mendukung filter status, delivery type, product type, date range, dan pencarian nomor pesanan.
2. **Product Type Filtering**: Filter orders berdasarkan product type (`grocery`, `pharmacy`, `general`) untuk memisahkan order sembako dan apotek.
3. **Product Types Field**: Setiap order di list response menyertakan field `product_types` (array) yang berisi unique product types dalam order tersebut.
4. **Order Detail**: Menampilkan detail lengkap pesanan termasuk semua item, dikelompokkan per store.
5. **Tracking Information**: Order detail menyertakan informasi tracking lengkap:
    - `tracking_number`: Nomor resi pengiriman
    - `courier`: Informasi kurir (nama, telepon)
    - `latest_tracking`: Status tracking terbaru (status, notes, lokasi, foto)
    - `tracking_history`: History lengkap semua status tracking dari awal sampai terbaru
6. **Cancel Order**: Hanya dapat dilakukan untuk pesanan dengan status `pending` atau `confirmed`. Stok otomatis dikembalikan.
7. **Confirm Delivery**: Member dapat mengkonfirmasi pesanan diterima hanya saat status `on_delivery`.

---

## Checkout

### 1. Checkout

**POST** `/api/orders/checkout`

Membuat pesanan dari item-item dalam keranjang. Setelah checkout berhasil, keranjang akan dikosongkan dan stok produk akan dikurangi.

**Catatan Penting:**

-   **Filter by Type**: Gunakan parameter `type` untuk checkout hanya produk sembako (`grocery`) atau apotek (`pharmacy`). Ini memungkinkan checkout terpisah untuk cart sembako dan apotek.
-   **Tanpa Filter Type**: Jika tidak menyertakan parameter `type`, semua item dalam cart akan di-checkout (backward compatibility).
-   **Cart Clearing**: Hanya cart items yang di-checkout yang akan dihapus dari keranjang. Cart items dengan type berbeda tetap tersimpan.

#### Request Body

| Parameter             | Type    | Required | Description                                                                                         |
| --------------------- | ------- | -------- | --------------------------------------------------------------------------------------------------- |
| `type`                | string  | No       | Filter cart by product type: `grocery`, `pharmacy`, `general` (untuk checkout terpisah)             |
| `delivery_type`       | string  | Yes      | Tipe pengiriman: `pickup` atau `delivery`                                                           |
| `delivery_address_id` | integer | Yes\*    | ID alamat pengiriman (wajib jika `delivery_type` = `delivery`)                                      |
| `payment_method_id`   | integer | Yes      | ID metode pembayaran                                                                                |
| `prescription_file`   | file    | No       | File resep dokter (jpg, jpeg, png, pdf, max 5MB) - wajib untuk produk farmasi yang memerlukan resep |
| `transfer_proof`      | file    | No       | File bukti transfer (jpg, jpeg, png, pdf, max 5MB)                                                  |
| `order_notes`         | string  | No       | Catatan pesanan (max 1000 karakter)                                                                 |
| `delivery_fee`        | decimal | No       | Biaya pengiriman (default: 0)                                                                       |
| `admin_fee`           | decimal | No       | Biaya admin (default: 0)                                                                            |
| `discount`            | decimal | No       | Diskon (default: 0)                                                                                 |

#### Example Request (Checkout Semua Cart)

```json
{
    "delivery_type": "delivery",
    "delivery_address_id": 1,
    "payment_method_id": 1,
    "order_notes": "Tolong diantar pagi hari",
    "delivery_fee": 0,
    "admin_fee": 0,
    "discount": 0
}
```

#### Example Request (Checkout Hanya Cart Sembako)

```json
{
    "type": "grocery",
    "delivery_type": "delivery",
    "delivery_address_id": 1,
    "payment_method_id": 1,
    "order_notes": "Tolong diantar pagi hari",
    "delivery_fee": 0,
    "admin_fee": 0,
    "discount": 0
}
```

#### Example Request (Checkout Hanya Cart Apotek)

```json
{
    "type": "pharmacy",
    "delivery_type": "delivery",
    "delivery_address_id": 1,
    "payment_method_id": 1,
    "prescription_file": "[file]",
    "order_notes": "Tolong diantar pagi hari",
    "delivery_fee": 0,
    "admin_fee": 0,
    "discount": 0
}
```

#### Request dengan Prescription File (Form Data)

```
POST /api/orders/checkout
Content-Type: multipart/form-data

delivery_type: delivery
delivery_address_id: 1
payment_method_id: 1
prescription_file: [file]
order_notes: Tolong diantar pagi hari
```

#### Request dengan Transfer Proof (Form Data)

```
POST /api/orders/checkout
Content-Type: multipart/form-data

delivery_type: delivery
delivery_address_id: 1
payment_method_id: 1
transfer_proof: [file]
order_notes: Tolong diantar pagi hari
```

#### Request dengan Prescription File dan Transfer Proof (Form Data)

```
POST /api/orders/checkout
Content-Type: multipart/form-data

delivery_type: delivery
delivery_address_id: 1
payment_method_id: 1
prescription_file: [file]
transfer_proof: [file]
order_notes: Tolong diantar pagi hari
```

#### Response

```json
{
    "success": true,
    "message": "Pesanan berhasil dibuat",
    "data": {
        "id": 1,
        "order_number": "ORD-20250127-0001",
        "status": "pending",
        "delivery_type": "delivery",
        "subtotal": 195000,
        "discount": 0,
        "delivery_fee": 0,
        "admin_fee": 0,
        "total_amount": 195000,
        "delivery_address": {
            "id": 1,
            "label": "Rumah",
            "recipient_name": "John Doe",
            "recipient_phone": "081234567890",
            "address": "Jl. Merdeka No. 123",
            "village": "Kelurahan Contoh",
            "postal_code": "12345"
        },
        "payment_method": {
            "id": 1,
            "name": "Transfer Bank",
            "type": "bank_transfer"
        },
        "prescription_file": null,
        "transfer_proof": "http://localhost:8000/storage/orders/transfer_proof/xxx.jpg",
        "order_notes": "Tolong diantar pagi hari",
        "order_date": "2025-01-27",
        "stores": [
            {
                "store": {
                    "id": 1,
                    "name": "Toko Sembako Sejahtera",
                    "store_type": "grocery"
                },
                "items": [
                    {
                        "id": 1,
                        "product": {
                            "id": 1,
                            "name": "Beras Premium 5kg",
                            "sku": "BER001"
                        },
                        "quantity": 2,
                        "unit_price": 75000,
                        "subtotal": 150000
                    }
                ],
                "store_subtotal": 150000
            },
            {
                "store": {
                    "id": 2,
                    "name": "Apotek Sehat",
                    "store_type": "pharmacy"
                },
                "items": [
                    {
                        "id": 2,
                        "product": {
                            "id": 2,
                            "name": "Paracetamol 500mg",
                            "sku": "OBT001"
                        },
                        "quantity": 3,
                        "unit_price": 15000,
                        "subtotal": 45000
                    }
                ],
                "store_subtotal": 45000
            }
        ],
        "created_at": "2025-01-27 10:30:00",
        "payment": {
            "mode": "automatic",
            "provider": "btn",
            "channel": "virtual_account",
            "session_id": 20,
            "virtual_account_no": "96663000000000001",
            "amount": 195000,
            "expired_at": "2026-07-16T12:30:00+07:00",
            "status": "pending",
            "va_strategy": "primary",
            "is_primary_va": true
        }
    }
}
```

> Objek `payment` (instruksi VA) hanya muncul jika metode pembayaran `payment_mode = automatic`. FE wajib menampilkan `virtual_account_no` ke user. Lihat [payment-gateway.md](./payment-gateway.md).

---

## Error Responses

### 422 Validation Error

```json
{
    "success": false,
    "message": "Keranjang kosong. Tidak dapat melakukan checkout"
}
```

atau (jika menggunakan filter type):

```json
{
    "success": false,
    "message": "Keranjang grocery kosong. Tidak dapat melakukan checkout"
}
```

```json
{
    "success": false,
    "message": "Validasi gagal",
    "errors": [
        "Produk 'Beras Premium 5kg' tidak aktif lagi",
        "Stok 'Paracetamol 500mg' tidak mencukupi. Stok tersedia: 2"
    ]
}
```

```json
{
    "success": false,
    "message": "Resep dokter diperlukan untuk produk farmasi yang memerlukan resep"
}
```

### 404 Not Found

```json
{
    "success": false,
    "message": "Alamat pengiriman tidak ditemukan atau tidak aktif"
}
```

```json
{
    "success": false,
    "message": "Metode pembayaran tidak ditemukan atau tidak aktif"
}
```

---

## Order Management

### 1. List Orders

**GET** `/api/orders`

Mendapatkan daftar pesanan untuk anggota yang sedang login dengan berbagai filter.

#### Query Parameters

| Parameter       | Type   | Required | Description                                                                                                            |
| --------------- | ------ | -------- | ---------------------------------------------------------------------------------------------------------------------- |
| `per_page`      | int    | No       | Jumlah item per halaman (default: 15)                                                                                  |
| `status`        | string | No       | Filter status (pending, confirmed, processed, on_delivery, delivered, completed, cancelled). Bisa multiple dengan koma |
| `delivery_type` | string | No       | Filter tipe pengiriman (`pickup` atau `delivery`)                                                                      |
| `type`          | string | No       | Filter berdasarkan product type (`grocery`, `pharmacy`, `general`) untuk memisahkan order sembako dan apotek           |
| `start_date`    | string | No       | Filter tanggal mulai (format: YYYY-MM-DD)                                                                              |
| `end_date`      | string | No       | Filter tanggal akhir (format: YYYY-MM-DD)                                                                              |
| `search`        | string | No       | Pencarian berdasarkan nomor pesanan                                                                                    |

#### Example Request

```
GET /api/orders?status=pending,confirmed&delivery_type=delivery&per_page=10
GET /api/orders?type=grocery   # Hanya order sembako
GET /api/orders?type=pharmacy  # Hanya order apotek
```

#### Response

```json
{
    "success": true,
    "message": "Daftar pesanan berhasil diambil",
    "data": {
        "orders": [
            {
                "id": 1,
                "order_number": "ORD-20250127-0001",
                "status": "pending",
                "delivery_type": "delivery",
                "total_amount": 205000,
                "product_types": ["grocery"],
                "tracking_number": "RESI123456789",
                "courier": {
                    "id": 1,
                    "name": "John Courier",
                    "phone": "081234567890"
                },
                "latest_tracking": {
                    "status": "on_the_way",
                    "notes": "Sedang dalam perjalanan",
                    "latitude": -6.2088,
                    "longitude": 106.8456,
                    "photo": "http://localhost:8000/storage/delivery-tracking/photo.jpg",
                    "updated_at": "2025-01-27 14:30:00"
                },
                "delivery_address": {
                    "id": 1,
                    "label": "Rumah",
                    "address": "Jl. Merdeka No. 123",
                    "village": "Kelurahan Contoh"
                },
                "payment_method": {
                    "id": 1,
                    "name": "Transfer Bank"
                },
                "order_date": "2025-01-27",
                "created_at": "2025-01-27 10:30:00"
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

---

### 2. Get Order Detail

**GET** `/api/orders/{id}`

Mendapatkan detail lengkap pesanan termasuk semua item dan informasi pengiriman.

#### Example Request

```
GET /api/orders/1
```

#### Response

```json
{
    "success": true,
    "message": "Detail pesanan berhasil diambil",
    "data": {
        "id": 1,
        "order_number": "ORD-20250127-0001",
        "status": "pending",
        "delivery_type": "delivery",
        "subtotal": 195000,
        "discount": 0,
        "delivery_fee": 0,
        "admin_fee": 0,
        "total_amount": 195000,
        "tracking_number": "RESI123456789",
        "courier": {
            "id": 1,
            "name": "John Courier",
            "phone": "081234567890"
        },
        "courier_assigned_at": "2025-01-27 10:00:00",
        "courier_notes": "Kurir akan mengambil paket pagi hari",
        "latest_tracking": {
            "status": "on_the_way",
            "notes": "Sedang dalam perjalanan",
            "latitude": -6.2088,
            "longitude": 106.8456,
            "photo": "http://localhost:8000/storage/delivery-tracking/photo.jpg",
            "updated_at": "2025-01-27 14:30:00"
        },
        "tracking_history": [
            {
                "id": 1,
                "status": "assigned",
                "notes": "Kurir telah ditugaskan",
                "latitude": null,
                "longitude": null,
                "photo": null,
                "courier": {
                    "id": 1,
                    "name": "John Courier",
                    "phone": "081234567890"
                },
                "created_at": "2025-01-27 10:00:00",
                "updated_at": "2025-01-27 10:00:00"
            },
            {
                "id": 2,
                "status": "picked_up",
                "notes": "Paket telah diambil",
                "latitude": -6.2088,
                "longitude": 106.8456,
                "photo": "http://localhost:8000/storage/delivery-tracking/pickup.jpg",
                "courier": {
                    "id": 1,
                    "name": "John Courier",
                    "phone": "081234567890"
                },
                "created_at": "2025-01-27 11:00:00",
                "updated_at": "2025-01-27 11:00:00"
            },
            {
                "id": 3,
                "status": "on_the_way",
                "notes": "Sedang dalam perjalanan",
                "latitude": -6.2088,
                "longitude": 106.8456,
                "photo": null,
                "courier": {
                    "id": 1,
                    "name": "John Courier",
                    "phone": "081234567890"
                },
                "created_at": "2025-01-27 14:30:00",
                "updated_at": "2025-01-27 14:30:00"
            }
        ],
        "delivery_address": {
            "id": 1,
            "label": "Rumah",
            "recipient_name": "John Doe",
            "recipient_phone": "081234567890",
            "address": "Jl. Merdeka No. 123",
            "village": "Kelurahan Contoh",
            "postal_code": "12345"
        },
        "payment_method": {
            "id": 1,
            "name": "Transfer Bank",
            "type": "bank_transfer"
        },
        "prescription_file": null,
        "transfer_proof": null,
        "order_notes": "Tolong diantar pagi hari",
        "cancellation_reason": null,
        "order_date": "2025-01-27",
        "confirmation_date": null,
        "delivery_date": null,
        "completed_date": null,
        "stores": [
            {
                "store": {
                    "id": 1,
                    "name": "Toko Sembako Sejahtera",
                    "store_type": "grocery",
                    "logo": "http://localhost:8000/storage/stores/logo-1.png"
                },
                "items": [
                    {
                        "id": 1,
                        "product": {
                            "id": 1,
                            "name": "Beras Premium 5kg",
                            "sku": "BER001",
                            "type": "grocery",
                            "images": [
                                "http://localhost:8000/storage/products/beras-1.jpg"
                            ]
                        },
                        "quantity": 2,
                        "unit_price": 75000,
                        "subtotal": 150000
                    }
                ],
                "store_subtotal": 150000
            }
        ],
        "created_at": "2025-01-27 10:30:00",
        "updated_at": "2025-01-27 10:30:00"
    }
}
```

---

### 3. Cancel Order

**PUT** `/api/orders/{id}/cancel`

Membatalkan pesanan. Hanya dapat dilakukan untuk pesanan dengan status `pending` atau `confirmed`. Stok produk akan dikembalikan otomatis.

#### Request Body

| Parameter             | Type   | Required | Description                          |
| --------------------- | ------ | -------- | ------------------------------------ |
| `cancellation_reason` | string | No       | Alasan pembatalan (max 500 karakter) |

#### Example Request

```json
{
    "cancellation_reason": "Tidak jadi membeli"
}
```

#### Response

```json
{
    "success": true,
    "message": "Pesanan berhasil dibatalkan",
    "data": {
        "id": 1,
        "order_number": "ORD-20250127-0001",
        "status": "cancelled",
        "cancellation_reason": "Tidak jadi membeli"
    }
}
```

---

### 4. Confirm Delivery

**PUT** `/api/orders/{id}/confirm-delivery`

Mengkonfirmasi bahwa pesanan telah diterima. Hanya dapat dilakukan untuk pesanan dengan status `on_delivery`.

#### Example Request

```
PUT /api/orders/1/confirm-delivery
```

#### Response

```json
{
    "success": true,
    "message": "Pesanan berhasil dikonfirmasi sebagai diterima",
    "data": {
        "id": 1,
        "order_number": "ORD-20250127-0001",
        "status": "delivered",
        "delivery_date": "2025-01-27"
    }
}
```

---

## Error Responses

### 422 Validation Error

```json
{
    "success": false,
    "message": "Pesanan tidak dapat dibatalkan karena sudah diproses"
}
```

```json
{
    "success": false,
    "message": "Pesanan hanya dapat dikonfirmasi saat status \"on_delivery\""
}
```

### 404 Not Found

```json
{
    "success": false,
    "message": "Pesanan tidak ditemukan"
}
```
