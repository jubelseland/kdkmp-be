# Pagination

Kontrak pagination seragam untuk endpoint list yang memakai `LengthAwarePaginator`.

## Bentuk respons

```json
{
  "success": true,
  "message": "Riwayat transaksi berhasil diambil",
  "data": {
    "transactions": []
  },
  "meta": {
    "pagination": {
      "current_page": 1,
      "last_page": 10,
      "per_page": 15,
      "total": 142,
      "from": 1,
      "to": 15
    }
  },
  "links": {
    "first": "http://127.0.0.1:8000/api/v1/savings/transactions?page=1",
    "last": "http://127.0.0.1:8000/api/v1/savings/transactions?page=10",
    "prev": null,
    "next": "http://127.0.0.1:8000/api/v1/savings/transactions?page=2"
  }
}
```

## Field

### `meta.pagination`

| Field | Tipe | Keterangan |
| --- | --- | --- |
| `current_page` | int | Halaman saat ini |
| `last_page` | int | Halaman terakhir |
| `per_page` | int | Item per halaman |
| `total` | int | Total item |
| `from` | int\|null | Indeks item pertama di halaman (null jika kosong) |
| `to` | int\|null | Indeks item terakhir di halaman (null jika kosong) |

### `links`

| Field | Tipe | Keterangan |
| --- | --- | --- |
| `first` | string\|null | URL halaman pertama |
| `last` | string\|null | URL halaman terakhir |
| `prev` | string\|null | URL halaman sebelumnya (`null` jika tidak ada) |
| `next` | string\|null | URL halaman berikutnya (`null` jika tidak ada) |

## Query parameter umum

| Param | Default | Catatan |
| --- | --- | --- |
| `page` | `1` | Nomor halaman |
| `per_page` | tergantung endpoint | Biasanya dibatasi (mis. max 100); invalid → `validation_failed` |

## Larangan (breaking lama)

Endpoint yang sudah dimigrasi **tidak** boleh mengembalikan:

- `pagination` di root JSON
- `pagination` di dalam `data`

Client lama yang membaca `response.pagination` harus pindah ke `response.meta.pagination`.

## Tips client

1. Render list dari `data.*`.
2. Kontrol pager dari `meta.pagination`.
3. Prefetch / infinite scroll boleh memakai `links.next` (hentikan jika `null`).
