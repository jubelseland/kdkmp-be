# Geocoding API Documentation

API untuk convert alamat menjadi koordinat GPS (geocoding) dan sebaliknya (reverse geocoding) menggunakan **Nominatim (OpenStreetMap)** - 100% GRATIS.

## Base URL
```
/api/geocoding
```

## Authentication
Endpoint ini memerlukan autentikasi menggunakan **Sanctum Bearer Token**.

Header yang diperlukan:
```
Authorization: Bearer {token}
Accept: application/json
```

---

## 1. Geocode (Alamat → Koordinat)

Convert alamat text menjadi koordinat GPS (latitude & longitude).

**Endpoint:**
```
POST /api/geocoding/geocode
```

**Request Body:**
```json
{
  "address": "Jl. Raya Kosambi No. 123, Tangerang, Banten",
  "country_code": "id"  // Optional, default: "id" (Indonesia)
}
```

**Parameters:**
- `address` (required, string, min:5): Alamat lengkap yang akan di-geocode
- `country_code` (optional, string, size:2): Kode negara ISO 3166-1 alpha-2 (default: "id")

**Response Success (200):**
```json
{
  "success": true,
  "message": "Geocoding berhasil",
  "data": {
    "latitude": -6.1754,
    "longitude": 106.6297,
    "display_name": "Jl. Raya Kosambi, Tangerang, Banten, Indonesia",
    "address_details": {
      "road": "Jl. Raya Kosambi",
      "suburb": "Kosambi",
      "city": "Tangerang",
      "state": "Banten",
      "country": "Indonesia",
      "postcode": "15211"
    },
    "formatted_coordinates": "-6.175400, 106.629700"
  }
}
```

**Response Error (404):**
```json
{
  "success": false,
  "message": "Alamat tidak ditemukan. Silakan coba dengan alamat yang lebih spesifik."
}
```

**Response Error (422):**
```json
{
  "success": false,
  "message": "Validasi gagal",
  "errors": {
    "address": ["The address field is required."]
  }
}
```

---

## 2. Reverse Geocode (Koordinat → Alamat)

Convert koordinat GPS menjadi alamat text.

**Endpoint:**
```
POST /api/geocoding/reverse-geocode
```

**Request Body:**
```json
{
  "latitude": -6.1754,
  "longitude": 106.6297
}
```

**Parameters:**
- `latitude` (required, numeric, between:-90,90): Latitude koordinat
- `longitude` (required, numeric, between:-180,180): Longitude koordinat

**Response Success (200):**
```json
{
  "success": true,
  "message": "Reverse geocoding berhasil",
  "data": {
    "address": "Jl. Raya Kosambi, Tangerang, Banten, Indonesia",
    "address_details": {
      "road": "Jl. Raya Kosambi",
      "suburb": "Kosambi",
      "city": "Tangerang",
      "state": "Banten",
      "country": "Indonesia",
      "postcode": "15211"
    },
    "coordinates": {
      "latitude": -6.1754,
      "longitude": 106.6297,
      "formatted": "-6.175400, 106.629700"
    }
  }
}
```

**Response Error (404):**
```json
{
  "success": false,
  "message": "Koordinat tidak valid atau tidak ditemukan alamat."
}
```

---

## 3. Validate Coordinates

Validasi apakah koordinat GPS valid.

**Endpoint:**
```
POST /api/geocoding/validate-coordinates
```

**Request Body:**
```json
{
  "latitude": -6.1754,
  "longitude": 106.6297
}
```

**Response Success (200):**
```json
{
  "success": true,
  "message": "Koordinat valid",
  "data": {
    "is_valid": true,
    "latitude": -6.1754,
    "longitude": 106.6297
  }
}
```

---

## Testing dengan cURL

### 1. Geocode (Alamat → Koordinat)
```bash
curl -X POST "http://localhost:8000/api/geocoding/geocode" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
    "address": "Jl. Raya Kosambi No. 123, Tangerang, Banten"
  }'
```

### 2. Reverse Geocode (Koordinat → Alamat)
```bash
curl -X POST "http://localhost:8000/api/geocoding/reverse-geocode" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
    "latitude": -6.1754,
    "longitude": 106.6297
  }'
```

---

## Integrasi dengan Member Address API

Setelah mendapatkan koordinat dari geocoding, Anda bisa langsung save ke member address:

```bash
# 1. Geocode alamat
RESPONSE=$(curl -X POST "http://localhost:8000/api/geocoding/geocode" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"address": "Jl. Raya Kosambi No. 123"}')

# 2. Extract latitude & longitude dari response
LAT=$(echo $RESPONSE | jq -r '.data.latitude')
LON=$(echo $RESPONSE | jq -r '.data.longitude')

# 3. Create member address dengan koordinat
curl -X POST "http://localhost:8000/api/member-addresses" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d "{
    \"label\": \"Rumah\",
    \"recipient_name\": \"John Doe\",
    \"recipient_phone\": \"08123456789\",
    \"address\": \"Jl. Raya Kosambi No. 123\",
    \"village_id\": 1,
    \"latitude\": $LAT,
    \"longitude\": $LON
  }"
```

---

## Notes

1. **Caching**: Hasil geocoding di-cache selama 24 jam untuk performa
2. **Rate Limiting**: Nominatim memiliki rate limit 1 request/second
3. **Accuracy**: Akurasi tergantung detail alamat yang diberikan
4. **Country Code**: Default "id" untuk Indonesia, bisa diganti (us, sg, my, dll)
5. **Free Service**: 100% gratis, tidak perlu API key

---

## Admin Panel - Map Picker

### Cara Menggunakan Map Picker di Filament

Admin dapat mengatur koordinat toko melalui **interactive map picker** di form Store:

1. **Buka Menu Stores** di admin panel
2. **Create/Edit Store**
3. **Scroll ke Section "Alamat Toko & Logo"**
4. **Gunakan Map Picker:**
   - Klik di peta untuk set lokasi
   - Atau drag marker untuk adjust posisi
   - Atau klik tombol "My Location" untuk gunakan lokasi saat ini
   - Koordinat (latitude & longitude) akan otomatis terisi

### Fitur Map Picker:
- ✅ **Interactive Map** - Klik atau drag marker
- ✅ **My Location Button** - Gunakan GPS device
- ✅ **Fullscreen Mode** - Lihat peta lebih besar
- ✅ **Zoom Controls** - Zoom in/out
- ✅ **OpenStreetMap** - Gratis, no API key
- ✅ **Auto-save Coordinates** - Latitude & longitude otomatis tersimpan

### Screenshot:
```
[Map Picker Interface]
┌─────────────────────────────────────────┐
│  🗺️  Lokasi Toko (Pilih di Peta)       │
├─────────────────────────────────────────┤
│                                         │
│         [Interactive Map]               │
│              📍 Marker                  │
│                                         │
│  [My Location] [Fullscreen] [+] [-]    │
└─────────────────────────────────────────┘
│ Latitude:  -6.175400  (auto-filled)    │
│ Longitude: 106.629700 (auto-filled)    │
└─────────────────────────────────────────┘
```

---

**Last Updated:** 2025-11-15
**Version:** 1.0.0

