# API Changelog: Multi Satuan Produk

Dokumen ini merangkum perubahan API terkait fitur multi satuan produk.  
Ditujukan untuk tim frontend/mobile agar bisa menyesuaikan integrasi sebelum/sesudah deploy.

## Ringkasan

| Aspek | Status |
|-------|--------|
| Breaking change | **Tidak ada** — endpoint & field lama tetap ada |
| Field baru | `units[]`, `product_unit` |
| Parameter baru | `product_unit_id` (opsional) di POST cart |
| Perilaku berubah | Validasi stok, deduplikasi cart, perhitungan harga & ongkir |

Produk lama (single unit) tetap berjalan tanpa perubahan di frontend, selama tidak perlu fitur multi satuan.

---

## Endpoint Terdampak

| Method | Endpoint | Perubahan |
|--------|----------|-----------|
| GET | `/api/products` | Response + `units[]` |
| GET | `/api/products/{id}` | Response + `units[]` |
| GET | `/api/cart` | Response + `product_unit`, `max_quantity` dihitung ulang |
| POST | `/api/cart` | Request + `product_unit_id` (opsional), response + `product_unit` |
| PUT | `/api/cart/{id}` | Perilaku validasi stok & harga tier berubah |
| POST | `/api/orders` | Response item + `product_unit` |
| GET | `/api/orders` | Response item + `product_unit` |
| GET | `/api/orders/{id}` | Response item + `product_unit` |
| GET | `/api/courier/orders/{id}` | Response item + `product_unit` |

---

## 1. GET `/api/products` & GET `/api/products/{id}`

### Before

```json
{
  "id": 1,
  "sku": "AM600",
  "name": "Air Mineral 600ml",
  "selling_price": 4000,
  "member_selling_price": 3800,
  "unit": "pcs",
  "stock_quantity": 72,
  "store": { },
  "categories": [ ]
}
```

### After

```json
{
  "id": 1,
  "sku": "AM600",
  "name": "Air Mineral 600ml",
  "selling_price": 4000,
  "member_selling_price": 3800,
  "unit": "pcs",
  "stock_quantity": 72,
  "store": { },
  "categories": [ ],
  "units": [
    {
      "id": 10,
      "label": "Pcs",
      "unit": "pcs",
      "conversion_factor": 1,
      "selling_price": 4000,
      "member_selling_price": 3800,
      "is_default": true,
      "tiers": []
    },
    {
      "id": 11,
      "label": "Dus (24 Pcs)",
      "unit": "dus",
      "conversion_factor": 24,
      "selling_price": 84000,
      "member_selling_price": 80000,
      "is_default": false,
      "tiers": [
        {
          "id": 5,
          "min_quantity": 2,
          "price": 80000,
          "member_price": 76000
        }
      ]
    }
  ]
}
```

### Catatan Field

| Field | Keterangan |
|-------|------------|
| `units` | Array satuan aktif. Produk single-unit tetap punya 1 item (`conversion_factor: 1`) |
| `units[].is_default` | Satuan default jika user tidak memilih satuan |
| `units[].conversion_factor` | Berapa base unit per 1 satuan transaksi (mis. 24 pcs per dus) |
| `units[].tiers` | Harga grosir per satuan; `min_quantity` relatif terhadap qty cart **dalam satuan tersebut** |
| `stock_quantity` (root) | Tetap dalam **base unit** (pcs), bukan qty dus/karton |
| `selling_price` (root) | Harga efektif satuan default untuk anggota yang login |

### Action Frontend

- Tampilkan picker satuan dari `units[]`
- Jangan hitung tier di client — kirim `product_unit_id` + `quantity`, server yang hitung via `effectivePrice()`

---

## 2. POST `/api/cart` — Tambah ke Keranjang

### Before

**Request:**

```json
{
  "product_id": 1,
  "quantity": 2
}
```

**Response:**

```json
{
  "cart_item": {
    "id": 5,
    "product": {
      "id": 1,
      "name": "Air Mineral",
      "selling_price": 4000
    },
    "quantity": 2,
    "unit_price": 4000,
    "total_price": 8000
  }
}
```

### After

**Request** — `product_unit_id` opsional:

```json
{
  "product_id": 1,
  "quantity": 2,
  "product_unit_id": 11
}
```

**Response:**

```json
{
  "cart_item": {
    "id": 5,
    "product": {
      "id": 1,
      "name": "Air Mineral",
      "selling_price": 84000
    },
    "quantity": 2,
    "product_unit": {
      "id": 11,
      "label": "Dus (24 Pcs)",
      "unit": "dus",
      "conversion_factor": 24
    },
    "unit_price": 80000,
    "total_price": 160000
  }
}
```

### Perubahan Perilaku

| Aspek | Before | After |
|-------|--------|-------|
| Request param | `product_id`, `quantity` | + `product_unit_id` (nullable) |
| Tanpa `product_unit_id` | — | Pakai satuan `is_default: true` |
| Deduplikasi cart | Per `product_id` saja | Per **`product_id` + `product_unit_id`** |
| Validasi stok | `quantity ≤ stock_quantity` | `quantity × conversion_factor ≤ stock_quantity` |
| Harga | Harga produk root | `effectivePrice(qty, memberId)` per satuan (termasuk tier) |

### Contoh Validasi Stok

Stok = 72 pcs (base unit):

- 3 dus (3 × 24 = 72) → **boleh**
- 4 dus (96 pcs) → **422** `"Jumlah melebihi stok yang tersedia. Stok tersedia: 72"`

### Action Frontend

- Kirim `product_unit_id` saat user memilih satuan
- Produk sama dengan satuan berbeda = **2 baris cart terpisah**
- Jangan kirim ulang tanpa `product_unit_id` jika user sudah memilih satuan spesifik

---

## 3. GET `/api/cart` — Lihat Keranjang

### Before

```json
{
  "items": [
    {
      "id": 5,
      "product": {
        "id": 1,
        "name": "Air Mineral",
        "stock_quantity": 72
      },
      "quantity": 2,
      "unit_price": 4000,
      "total_price": 8000,
      "is_available": true,
      "max_quantity": 72
    }
  ]
}
```

### After

```json
{
  "items": [
    {
      "id": 5,
      "product": {
        "id": 1,
        "name": "Air Mineral",
        "stock_quantity": 72
      },
      "quantity": 2,
      "product_unit": {
        "id": 11,
        "label": "Dus (24 Pcs)",
        "unit": "dus",
        "conversion_factor": 24
      },
      "unit_price": 80000,
      "total_price": 160000,
      "is_available": true,
      "max_quantity": 3
    }
  ]
}
```

### Perubahan Field

| Field | Before | After |
|-------|--------|-------|
| `product_unit` | Tidak ada | Object satuan (bisa `null` untuk data cart lama) |
| `max_quantity` | = `stock_quantity` | = `floor(stock_quantity / conversion_factor)` |
| `unit_price` | Harga root produk | Harga efektif per satuan (termasuk tier) |

### Action Frontend

- Tampilkan label satuan: `product_unit.label`
- Batasi stepper qty ke `max_quantity`, bukan `stock_quantity`

---

## 4. PUT `/api/cart/{id}` — Update Qty

### Request (tidak berubah)

```json
{
  "quantity": 3
}
```

### Perubahan Perilaku

- Validasi stok: `quantity × conversion_factor ≤ stock_quantity`
- `unit_price` di-recalculate saat qty berubah (tier bisa aktif/nonaktif)

### Action Frontend

Setelah update qty, **gunakan `unit_price` dari response** — jangan asumsikan harga tetap.

---

## 5. POST `/api/orders` — Checkout

### Request (tidak berubah)

```json
{
  "payment_method_id": 1,
  "delivery_type": "pickup"
}
```

Checkout membaca cart yang sudah memiliki `product_unit_id`. Tidak ada field baru di request.

### Response Item — Before

```json
{
  "quantity": 2,
  "unit_price": 4000,
  "subtotal": 8000
}
```

### Response Item — After

```json
{
  "quantity": 2,
  "product_unit": {
    "id": 11,
    "label": "Dus (24 Pcs)",
    "conversion_factor": 24
  },
  "unit_price": 80000,
  "subtotal": 160000
}
```

### Perubahan Perilaku (Internal)

| Aspek | Detail |
|-------|--------|
| Pengurangan stok | `quantity × conversion_factor` base unit |
| Ongkir (delivery) | Berat = `weight × (quantity × conversion_factor)` |
| Harga final | Dari `effectivePrice()` per satuan saat checkout |
| Snapshot | `product_unit_id`, `unit_label`, `conversion_factor` disimpan di `order_details` |

---

## 6. GET `/api/orders` & GET `/api/orders/{id}`

### Before

```json
{
  "quantity": 2,
  "unit_price": 4000,
  "subtotal": 8000
}
```

### After

```json
{
  "quantity": 2,
  "product_unit": {
    "id": 11,
    "label": "Dus (24 Pcs)",
    "conversion_factor": 24
  },
  "unit_price": 80000,
  "subtotal": 160000
}
```

### Action Frontend

Tampilkan `"2 Dus (24 Pcs)"` bukan hanya `"2 pcs"`.

---

## 7. API Kurir — GET `/api/courier/orders/{id}`

### Before

```json
{
  "items": [
    {
      "product_name": "Air Mineral",
      "quantity": 2,
      "price": 4000
    }
  ]
}
```

### After

```json
{
  "items": [
    {
      "product_name": "Air Mineral",
      "quantity": 2,
      "product_unit": {
        "id": 11,
        "label": "Dus (24 Pcs)",
        "conversion_factor": 24
      },
      "price": 80000,
      "subtotal": 160000
    }
  ]
}
```

---

## Migration Guide Frontend

### Prioritas 1 — Wajib jika pakai multi satuan

1. Parse field `units[]` dari `GET /api/products`
2. Tampilkan UI picker satuan sebelum add-to-cart
3. Kirim `product_unit_id` di `POST /api/cart`
4. Tampilkan `product_unit.label` di cart & order history
5. Gunakan `max_quantity` dari `GET /api/cart` (bukan `stock_quantity` langsung)
6. Refresh harga dari response setelah update qty (tier bisa berubah)

### Prioritas 2 — Backward compatible (boleh nanti)

- Produk lama tanpa picker satuan tetap jalan (fallback ke default unit)
- Field `product_unit` bisa `null` untuk cart/order lama sebelum deploy
- Field `unit` di root produk tetap ada (satuan dasar / base unit)

### Yang TIDAK perlu dihitung di frontend

| Logic | Handler |
|-------|---------|
| Tier / harga grosir | Server (`ProductUnit::effectivePrice()`) |
| Validasi stok base unit | Server |
| Harga anggota per satuan | Server |
| Snapshot satuan di order | Server (disimpan saat checkout) |

---

## Contoh Flow Lengkap

```
1. GET /api/products/5
   → baca units[], tampilkan "Pcs" dan "Dus (24 Pcs)"

2. User pilih "Dus", qty = 2
   → POST /api/cart { product_id: 5, product_unit_id: 11, quantity: 2 }
   → Response: unit_price = 80000 (tier aktif, min_qty = 2)

3. User turunkan qty jadi 1
   → PUT /api/cart/5 { quantity: 1 }
   → Response: unit_price = 84000 (tier nonaktif)

4. POST /api/orders { payment_method_id: 1, delivery_type: "pickup" }
   → Order detail: product_unit.label = "Dus (24 Pcs)", conversion_factor = 24
   → Stok berkurang 24 pcs (1 dus)
```

---

## Model Data Referensi

### ProductUnit

| Field | Tipe | Keterangan |
|-------|------|------------|
| `id` | int | ID satuan |
| `label` | string | Label tampilan, mis. `"Dus (24 Pcs)"` |
| `unit` | string | Kode satuan, mis. `"dus"`, `"pcs"` |
| `conversion_factor` | int | Konversi ke base unit (min 1) |
| `selling_price` | float | Harga jual normal per satuan ini |
| `member_selling_price` | float\|null | Harga anggota per satuan ini |
| `is_default` | bool | Satuan default jika tidak dipilih |
| `is_active` | bool | Hanya satuan aktif yang dikembalikan API |
| `tiers` | array | Tier harga grosir |

### ProductUnitTier

| Field | Tipe | Keterangan |
|-------|------|------------|
| `id` | int | ID tier |
| `min_quantity` | int | Qty minimum **dalam satuan transaksi** |
| `price` | float | Harga tier normal |
| `member_price` | float\|null | Harga tier anggota |

### Snapshot di Order / Cart

Saat checkout, server menyimpan snapshot satuan agar historis tidak berubah meski master produk diubah:

| Field | Keterangan |
|-------|------------|
| `product_unit_id` | ID satuan saat transaksi |
| `unit_label` | Label satuan saat transaksi |
| `conversion_factor` | Faktor konversi saat transaksi |

---

## Error Response

### Stok tidak cukup (422)

```json
{
  "success": false,
  "message": "Jumlah melebihi stok yang tersedia. Stok tersedia: 72"
}
```

### Satuan tidak valid (422)

```json
{
  "success": false,
  "message": "Satuan produk tidak valid atau tidak aktif"
}
```

### Checkout — stok tidak cukup (422)

```json
{
  "success": false,
  "message": "Validasi gagal",
  "errors": {
    "items": [
      "Stok 'Air Mineral 600ml' tidak mencukupi. Stok tersedia: 72"
    ]
  }
}
```

---

## Testing

Automated test tersedia di:

- `tests/Feature/Api/CartMultiUnitTest.php`
- `tests/Unit/ProductUnitTest.php`

Jalankan:

```bash
php artisan test tests/Feature/Api/CartMultiUnitTest.php tests/Unit/ProductUnitTest.php
```

---

## Dokumen Terkait

- [UAT Multi Satuan POS](./UAT_MULTI_SATUAN_POS.md) — skenario UAT admin/kasir
