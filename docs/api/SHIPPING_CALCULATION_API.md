# Shipping Calculation API Documentation

API endpoint untuk menghitung ongkir secara otomatis berdasarkan jarak GPS dan berat produk.

## Base URL
```
/api/orders
```

## Authentication
Endpoint ini memerlukan autentikasi menggunakan **Sanctum Bearer Token**.

Header yang diperlukan:
```
Authorization: Bearer {token}
Accept: application/json
```

---

## Calculate Shipping Fee

Menghitung estimasi ongkir sebelum checkout berdasarkan jarak GPS dan berat produk.

**Endpoint:**
```
POST /api/orders/calculate-shipping
```

**Request Body:**
```json
{
  "store_id": 1,
  "delivery_address_id": 5,
  "cart_item_ids": [1, 2, 3]  // Optional: jika tidak diisi, akan hitung semua cart items
}
```

**Parameters:**
- `store_id` (required, integer): ID toko
- `delivery_address_id` (required, integer): ID alamat pengiriman member
- `cart_item_ids` (optional, array): Array ID cart items yang akan dihitung beratnya

**Response Success (200):**
```json
{
  "success": true,
  "message": "Perhitungan ongkir berhasil",
  "data": {
    "distance": 5.23,
    "base_fee": 10460,
    "weight_fee": 5000,
    "total_fee": 15460,
    "breakdown": {
      "distance_km": 5.23,
      "price_per_km": 2000,
      "minimum_distance_km": 4,
      "minimum_fee": 2000,
      "minimum_applied": false,
      "weight_kg": 6.5,
      "weight_threshold_kg": 5,
      "weight_threshold_exceeded": true,
      "additional_fee": 5000
    },
    "formatted": {
      "distance": "5,23 km",
      "base_fee": "Rp 10.460",
      "weight_fee": "Rp 5.000",
      "total_fee": "Rp 15.460"
    }
  }
}
```

**Response Error (404 - Alamat tidak ditemukan):**
```json
{
  "success": false,
  "message": "Alamat pengiriman tidak ditemukan"
}
```

**Response Error (422 - Koordinat belum diatur):**
```json
{
  "success": false,
  "message": "Koordinat alamat pengiriman belum diatur. Silakan update alamat dengan koordinat GPS."
}
```

**Response Error (500 - Server error):**
```json
{
  "success": false,
  "message": "Gagal menghitung ongkir: [error message]"
}
```

---

## Auto-Calculate di Checkout

Saat melakukan checkout, ongkir akan **otomatis dihitung** jika:
1. `delivery_type` = `'delivery'`
2. `delivery_fee` tidak di-set manual (kosong/null)
3. `delivery_address_id` tersedia
4. Alamat pengiriman memiliki koordinat GPS (latitude & longitude)

**Endpoint:**
```
POST /api/orders/checkout
```

**Request Body:**
```json
{
  "delivery_type": "delivery",
  "delivery_address_id": 5,
  "payment_method_id": 1,
  "order_notes": "Catatan pesanan",
  "type": "grocery"
}
```

**Catatan:**
- Jika `delivery_fee` tidak diisi, sistem akan otomatis menghitung berdasarkan GPS
- Jika `delivery_fee` diisi manual, sistem akan menggunakan nilai manual tersebut
- Jika koordinat tidak tersedia, `delivery_fee` akan menjadi 0

---

## Formula Perhitungan

### 1. Hitung Jarak (Haversine Formula)
```
distance_km = calculateDistance(
    store_latitude,
    store_longitude,
    address_latitude,
    address_longitude
)
```

### 2. Hitung Base Fee
```
IF distance_km < minimum_distance_km:
    base_fee = minimum_fee
ELSE:
    base_fee = distance_km × price_per_km
```

### 3. Hitung Weight Fee
```
IF total_weight_kg > weight_threshold_kg:
    weight_fee = additional_fee
ELSE:
    weight_fee = 0
```

### 4. Total Ongkir
```
total_fee = base_fee + weight_fee
```

---

## Testing dengan cURL

### 1. Calculate Shipping (Preview)
```bash
curl -X POST "http://localhost:8000/api/orders/calculate-shipping" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
    "store_id": 1,
    "delivery_address_id": 5,
    "cart_item_ids": [1, 2, 3]
  }'
```

### 2. Checkout dengan Auto-Calculate
```bash
curl -X POST "http://localhost:8000/api/orders/checkout" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
    "delivery_type": "delivery",
    "delivery_address_id": 5,
    "payment_method_id": 1,
    "type": "grocery"
  }'
```

---

## Notes

1. **Koordinat GPS**: Pastikan toko dan alamat pengiriman sudah memiliki koordinat GPS
2. **Delivery Settings**: Admin harus mengatur tarif ongkir di menu "Pengaturan Ongkir"
3. **Berat Produk**: Pastikan produk sudah memiliki data berat (dalam kg)
4. **Multiple Stores**: Jika order dari beberapa toko, ongkir dihitung dari toko pertama
5. **Error Handling**: Jika perhitungan gagal, ongkir akan menjadi 0 dan order tetap bisa dibuat

---

**Last Updated:** 2025-11-15  
**Version:** 1.0.0

