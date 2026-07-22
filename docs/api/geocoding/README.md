# Geocoding API

Konversi alamat ↔ koordinat GPS (Nominatim / OpenStreetMap) dan validasi koordinat.

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md)

## Base path

```text
/api/v1/geocoding
```

## Auth & middleware

| Middleware | Catatan |
| --- | --- |
| Sanctum + `throttle:api` | Wajib |
| `throttle:geocoding` | Extra rate limit khusus modul |
| `member.exists` | **Tidak** — cukup user terautentikasi |

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| POST | `/geocoding/geocode` | Alamat → koordinat |
| POST | `/geocoding/reverse-geocode` | Koordinat → alamat |
| POST | `/geocoding/validate-coordinates` | Cek validitas lat/lng |

---

## 1. Geocode

`POST /api/v1/geocoding/geocode`

```json
{
  "address": "Jl. Merdeka No. 1 Jakarta",
  "country_code": "id"
}
```

| Field | Aturan |
| --- | --- |
| `address` | required, string, min 5, max 500 |
| `country_code` | opsional, 2 karakter (default `id`) |

**200**

```json
{
  "data": {
    "latitude": -6.2,
    "longitude": 106.8,
    "display_name": "Jl. Merdeka No. 1, Jakarta",
    "address_details": { "city": "Jakarta" },
    "formatted_coordinates": "-6.200000, 106.800000"
  }
}
```

| HTTP | `code` |
| --- | --- |
| 404 | `geocoding.address_not_found` |
| 422 | `validation_failed` |

---

## 2. Reverse geocode

`POST /api/v1/geocoding/reverse-geocode`

```json
{
  "latitude": -6.2,
  "longitude": 106.8
}
```

| Field | Aturan |
| --- | --- |
| `latitude` | required, −90…90 |
| `longitude` | required, −180…180 |

**200**

```json
{
  "data": {
    "address": "Jakarta Pusat",
    "address_details": { "city": "Jakarta" },
    "coordinates": {
      "latitude": -6.2,
      "longitude": 106.8,
      "formatted": "-6.200000, 106.800000"
    }
  }
}
```

| HTTP | `code` |
| --- | --- |
| 404 | `geocoding.coordinates_not_found` |
| 422 | `validation_failed` |

---

## 3. Validate coordinates

`POST /api/v1/geocoding/validate-coordinates`

```json
{ "latitude": -6.2, "longitude": 106.8 }
```

**200** — `data.is_valid` (boolean) + echo `latitude` / `longitude`.  
Pesan: “Koordinat valid” atau “Koordinat tidak valid” (HTTP tetap 200 jika request valid).

| HTTP | `code` |
| --- | --- |
| 422 | `validation_failed` |

---

## Ringkasan `code`

| `code` | HTTP | Kapan |
| --- | --- | --- |
| `geocoding.address_not_found` | 404 | Alamat tidak ditemukan provider |
| `geocoding.coordinates_not_found` | 404 | Koordinat tidak punya alamat |
| `validation_failed` | 422 | Body invalid |
| `too_many_requests` | 429 | Throttle geocoding/API |

## Catatan client

1. Path relatif terhadap `/api/v1`.
2. Provider eksternal (Nominatim) — sediakan fallback UX jika lambat/gagal.
3. Branch error lewat `code`, bukan teks `message`.
4. Ongkir marketplace memakai koordinat alamat; lihat [Marketplace — calculate-shipping](../marketplace/README.md).
