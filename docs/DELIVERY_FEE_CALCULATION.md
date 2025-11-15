# 📦 Dokumentasi Sistem Perhitungan Ongkir Berbasis GPS

**Tanggal Dibuat:** 14 November 2025
**Tanggal Implementasi:** 15 November 2025
**Status:** ✅ IMPLEMENTED

---

## 📋 Overview

Sistem perhitungan ongkir berbasis GPS yang memungkinkan setiap koperasi mengatur tarif pengiriman secara dinamis berdasarkan:

-   **Jarak** (dari koordinat toko ke koordinat alamat pengiriman)
-   **Berat produk** (charge tambahan jika melebihi threshold)
-   **Biaya minimal** (untuk jarak dekat)

---

## 🎯 Requirements

### Fitur Utama

1. ✅ Perhitungan ongkir otomatis berdasarkan jarak GPS
2. ✅ Pengaturan tarif per koperasi (admin bisa input)
3. ✅ Biaya minimal untuk jarak dekat (misal <4km = Rp2.000)
4. ✅ Charge tambahan untuk berat berlebih (misal >5kg = Rp5.000)
5. ✅ Koordinat toko disimpan di tabel `stores`
6. ✅ Unit berat sudah sesuai (kg) di tabel `products`

### Business Rules

-   Jika koordinat toko atau alamat belum ada → `delivery_fee = 0`
-   Charge tambahan berat dinamis (admin bisa atur di `delivery_settings`)
-   Satu koperasi punya satu pengaturan tarif (`delivery_settings`)

---

## 🗂️ Struktur Database

### 1. Tabel `stores` (Update)

**Migration:** `add_coordinates_to_stores_table.php`

```php
Schema::table('stores', function (Blueprint $table) {
    $table->decimal('latitude', 10, 8)->nullable()->after('address');
    $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
});
```

**Kolom:**

-   `latitude` (decimal 10,8, nullable) - Koordinat GPS latitude toko
-   `longitude` (decimal 11,8, nullable) - Koordinat GPS longitude toko

---

### 2. Tabel `delivery_settings` (Baru)

**Migration:** `create_delivery_settings_table.php`

```php
Schema::create('delivery_settings', function (Blueprint $table) {
    $table->id();
    $table->foreignId('cooperative_id')
        ->unique()
        ->constrained()
        ->cascadeOnDelete();
    $table->decimal('price_per_km', 10, 2)
        ->default(0)
        ->comment('Harga per kilometer (Rupiah)');
    $table->decimal('minimum_distance_km', 5, 2)
        ->default(0)
        ->comment('Jarak minimal untuk biaya minimal (km)');
    $table->decimal('minimum_fee', 10, 2)
        ->default(0)
        ->comment('Biaya minimal jika jarak < minimum_distance_km (Rupiah)');
    $table->decimal('weight_threshold_kg', 5, 2)
        ->default(0)
        ->comment('Threshold berat untuk charge tambahan (kg)');
    $table->decimal('additional_fee', 10, 2)
        ->default(0)
        ->comment('Charge tambahan jika berat > weight_threshold_kg (Rupiah)');
    $table->boolean('is_active')
        ->default(true);
    $table->timestamps();

    $table->index('cooperative_id');
});
```

**Kolom:**

-   `id` (PK)
-   `cooperative_id` (FK, unique) - Satu koperasi satu setting
-   `price_per_km` (decimal 10,2) - Tarif per km (contoh: 2000)
-   `minimum_distance_km` (decimal 5,2) - Jarak minimal (contoh: 4.00)
-   `minimum_fee` (decimal 10,2) - Biaya minimal (contoh: 2000)
-   `weight_threshold_kg` (decimal 5,2) - Threshold berat (contoh: 5.00)
-   `additional_fee` (decimal 10,2) - Charge tambahan (contoh: 5000)
-   `is_active` (boolean) - Status aktif
-   `timestamps`

---

## 📐 Logic Perhitungan

### Formula Perhitungan

```
1. Hitung Jarak (Haversine Formula)
   distance_km = calculateDistance(
       store_latitude,
       store_longitude,
       address_latitude,
       address_longitude
   )

2. Hitung Base Fee
   IF distance_km < minimum_distance_km:
       base_fee = minimum_fee
   ELSE:
       base_fee = distance_km × price_per_km

3. Hitung Weight Fee
   IF total_weight_kg > weight_threshold_kg:
       weight_fee = additional_fee
   ELSE:
       weight_fee = 0

4. Total Ongkir
   total_fee = base_fee + weight_fee
```

### Validasi

-   Jika `store.latitude` atau `store.longitude` null → return `delivery_fee = 0`
-   Jika `address.latitude` atau `address.longitude` null → return `delivery_fee = 0`
-   Jika `delivery_settings` tidak ada → return `delivery_fee = 0`

---

## 🔧 Komponen yang Akan Dibuat

### 1. Helper: `DistanceCalculator`

**File:** `app/Helpers/DistanceCalculator.php`

**Method:**

```php
public static function calculateDistance(
    float $lat1,
    float $lon1,
    float $lat2,
    float $lon2
): float
```

**Fungsi:**

-   Menghitung jarak antara dua koordinat GPS menggunakan Haversine formula
-   Return: jarak dalam kilometer (2 desimal)

**Formula Haversine:**

```
a = sin²(Δlat/2) + cos(lat1) × cos(lat2) × sin²(Δlon/2)
c = 2 × atan2(√a, √(1−a))
distance = R × c
```

Dimana R = radius bumi (6371 km)

---

### 2. Service: `DeliveryFeeCalculator`

**File:** `app/Services/DeliveryFeeCalculator.php`

**Method:**

```php
public function calculate(
    int $storeId,
    float $destinationLat,
    float $destinationLon,
    float $totalWeight = 0
): array
```

**Return:**

```php
[
    'distance' => 5.2,           // km
    'base_fee' => 10400,          // rupiah
    'weight_fee' => 5000,         // rupiah (jika berat > threshold)
    'total_fee' => 15400,         // rupiah
    'breakdown' => [
        'distance_km' => 5.2,
        'price_per_km' => 2000,
        'minimum_applied' => false,
        'weight_kg' => 6.5,
        'weight_threshold_exceeded' => true,
    ]
]
```

**Logic:**

1. Ambil koordinat toko dari `Store::find($storeId)`
2. Validasi koordinat (jika null, return 0)
3. Hitung jarak dengan `DistanceCalculator::calculateDistance()`
4. Ambil `DeliverySetting` untuk koperasi
5. Hitung base fee:
    - Jika jarak < `minimum_distance_km` → `minimum_fee`
    - Jika jarak >= `minimum_distance_km` → `jarak × price_per_km`
6. Hitung weight fee:
    - Jika `total_weight > weight_threshold_kg` → `additional_fee`
    - Jika tidak → 0
7. Total = base_fee + weight_fee

---

### 3. Model: `DeliverySetting`

**File:** `app/Models/DeliverySetting.php`

**Relationships:**

-   `belongsTo(Cooperative::class)`

**Fillable:**

```php
[
    'cooperative_id',
    'price_per_km',
    'minimum_distance_km',
    'minimum_fee',
    'weight_threshold_kg',
    'additional_fee',
    'is_active',
]
```

**Casts:**

```php
[
    'price_per_km' => 'decimal:2',
    'minimum_distance_km' => 'decimal:2',
    'minimum_fee' => 'decimal:2',
    'weight_threshold_kg' => 'decimal:2',
    'additional_fee' => 'decimal:2',
    'is_active' => 'boolean',
]
```

---

### 4. Update Model: `Store`

**File:** `app/Models/Store.php`

**Tambahan:**

-   `latitude` dan `longitude` di `$fillable`
-   Cast untuk `latitude` dan `longitude` (decimal:8)

---

### 5. Update Model: `Cooperative`

**File:** `app/Models/Cooperative.php`

**Tambahan:**

-   Relationship: `hasOne(DeliverySetting::class)`

---

## 🔄 Integrasi dengan API

### 1. Update `OrderController@checkout`

**File:** `app/Http/Controllers/Api/Order/OrderController.php`

**Perubahan:**

-   Sebelum create order, hitung ongkir otomatis
-   Ambil `store_id` dari produk pertama di cart (atau logic lain)
-   Ambil `delivery_address_id` dari request
-   Hitung total berat dari semua produk di cart
-   Panggil `DeliveryFeeCalculator::calculate()`
-   Set `delivery_fee` dari hasil perhitungan
-   Tetap allow override manual (untuk fleksibilitas admin)

**Pseudo Code:**

```php
// Hitung ongkir otomatis jika belum di-set
if (empty($request->delivery_fee) && $request->delivery_type === 'delivery') {
    $storeId = $cartItems->first()->product->store_id;
    $deliveryAddress = MemberAddress::find($request->delivery_address_id);

    if ($deliveryAddress && $deliveryAddress->latitude && $deliveryAddress->longitude) {
        // Hitung total berat
        $totalWeight = $cartItems->sum(function ($item) {
            return ($item->product->weight ?? 0) * $item->quantity;
        });

        // Hitung ongkir
        $feeCalculator = new DeliveryFeeCalculator();
        $feeResult = $feeCalculator->calculate(
            $storeId,
            $deliveryAddress->latitude,
            $deliveryAddress->longitude,
            $totalWeight
        );

        $deliveryFee = $feeResult['total_fee'];
    }
}
```

---

### 2. Endpoint Baru (Opsional)

**Route:** `GET /api/orders/calculate-shipping`

**Parameter:**

-   `store_id` (required)
-   `delivery_address_id` (required)
-   `product_ids[]` atau `cart_item_ids[]` (optional, untuk hitung berat)

**Response:**

```json
{
    "success": true,
    "data": {
        "distance": 5.2,
        "base_fee": 10400,
        "weight_fee": 5000,
        "total_fee": 15400,
        "breakdown": {
            "distance_km": 5.2,
            "price_per_km": 2000,
            "minimum_applied": false,
            "weight_kg": 6.5,
            "weight_threshold_exceeded": true
        }
    }
}
```

**Fungsi:** Preview ongkir sebelum checkout (untuk mobile app)

---

## 🎨 Admin Panel (Filament)

### 1. Update Form `Store`

**File:** `app/Filament/Resources/Stores/Schemas/StoreForm.php`

**Tambahan:**

-   Field `latitude` (numeric, step 0.00000001, range -90 sampai 90)
-   Field `longitude` (numeric, step 0.00000001, range -180 sampai 180)
-   Helper text: "Koordinat GPS toko untuk perhitungan ongkir"
-   Section: "Lokasi GPS" (opsional)

---

### 2. Resource `DeliverySetting`

**File:** `app/Filament/Resources/DeliverySettings/DeliverySettingResource.php`

**Konfigurasi:**

-   Scoped ke tenant (cooperative)
-   Navigation group: "Marketplace"
-   Navigation label: "Pengaturan Ongkir"

**Form Fields:**

```php
- price_per_km (TextInput, prefix 'Rp', suffix 'per km')
- minimum_distance_km (TextInput, suffix 'km')
- minimum_fee (TextInput, prefix 'Rp')
- weight_threshold_kg (TextInput, suffix 'kg')
- additional_fee (TextInput, prefix 'Rp')
- is_active (Toggle)
```

**Table Columns:**

-   price_per_km
-   minimum_distance_km
-   minimum_fee
-   weight_threshold_kg
-   additional_fee
-   is_active

**Auto-create:** Saat pertama kali akses (jika belum ada), buat dengan nilai default

---

### 3. Preview Ongkir di `OrderForm` (Opsional)

**File:** `app/Filament/Resources/Orders/Schemas/OrderForm.php`

**Fitur:**

-   Tampilkan breakdown ongkir jika ada `delivery_address_id` dan `store_id`
-   Live calculation saat alamat atau produk berubah

---

## 📝 Urutan Implementasi

### Fase 1: Database ✅ DONE

1. ✅ Migration: `add_coordinates_to_stores_table.php`
2. ✅ Migration: `create_delivery_settings_table.php`

### Fase 2: Models & Relationships ✅ DONE

1. ✅ Update model `Store` (tambah latitude, longitude)
2. ✅ Buat model `DeliverySetting`
3. ✅ Update model `Cooperative` (tambah relationship)

### Fase 3: Helper & Service ✅ DONE

1. ✅ Buat helper `DistanceCalculator` - `app/Helpers/DistanceCalculator.php`
2. ✅ Buat service `DeliveryFeeCalculator` - `app/Services/DeliveryFeeCalculator.php`
3. ✅ Helper untuk hitung total berat (integrated di OrderController)

### Fase 4: Integrasi API ✅ DONE

1. ✅ Update `OrderController@checkout` - Auto-calculate ongkir
2. ✅ Buat endpoint preview ongkir - `POST /api/orders/calculate-shipping`

### Fase 5: Admin Panel ✅ DONE

1. ✅ Update form `Store` (tambah koordinat)
2. ✅ Buat resource `DeliverySetting`
3. ⏳ Preview ongkir di `OrderForm` (opsional - belum)

### Fase 6: Testing & Refinement ⏳ PENDING

1. ⏳ Test perhitungan ongkir
2. ⏳ Test validasi koordinat
3. ⏳ Test edge cases

---

## ❓ Pertanyaan yang Perlu Dikonfirmasi

### 1. Multiple Stores

**Pertanyaan:** Jika order dari beberapa toko, bagaimana perhitungannya?

**Opsi:**

-   A) Hitung per toko, lalu total
-   B) Ambil toko utama (store_id dari produk pertama)
-   C) Lainnya?

**Status:** ⏳ Menunggu konfirmasi

---

### 2. Default Delivery Setting

**Pertanyaan:** Saat pertama kali, apakah auto-create dengan nilai default atau wajib admin set manual?

**Opsi:**

-   A) Auto-create dengan nilai default (misal: price_per_km = 2000, minimum_fee = 2000)
-   B) Wajib admin set manual (tidak ada default)

**Status:** ⏳ Menunggu konfirmasi

---

### 3. Endpoint Preview

**Pertanyaan:** Perlu endpoint terpisah untuk preview ongkir sebelum checkout?

**Opsi:**

-   A) Ya, buat endpoint `/api/orders/calculate-shipping`
-   B) Tidak, hitung langsung saat checkout

**Status:** ⏳ Menunggu konfirmasi

---

### 4. Unit

**Konfirmasi:**

-   ✅ `price_per_km` dalam Rupiah
-   ✅ `minimum_distance_km` dalam km
-   ✅ `weight_threshold_kg` dalam kg

**Status:** ✅ Sudah dikonfirmasi

---

## 📌 Catatan Penting

1. **Validasi Koordinat:**

    - Jika toko atau alamat belum punya koordinat → return `delivery_fee = 0`
    - Tampilkan warning di admin panel

2. **Default Delivery Setting:**

    - Saat pertama kali, bisa auto-create dengan nilai default
    - Atau wajib admin set manual

3. **Multiple Stores:**

    - Jika order dari beberapa toko, perlu logic:
        - Hitung ongkir per toko, lalu total
        - Atau ambil toko utama (store_id dari produk pertama)

4. **Caching (Opsional):**
    - Cache hasil perhitungan untuk alamat yang sama
    - Atau hitung real-time setiap kali

---

## 🔗 Referensi

-   [Haversine Formula](https://en.wikipedia.org/wiki/Haversine_formula)
-   [Distance Calculation](https://www.movable-type.co.uk/scripts/latlong.html)

---

**Last Updated:** 2025-01-XX  
**Version:** 1.0.0
