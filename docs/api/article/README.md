# Article API

Artikel/berita publik (tanpa autentikasi): daftar & detail berdasarkan slug.

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md) · [pagination](../_conventions/pagination.md)

## Base path

```text
/api/v1/articles
```

## Auth & middleware

| Middleware | Catatan |
| --- | --- |
| `throttle:api` | Ya |
| Auth / `member.exists` | **Tidak** — endpoint publik |

Hanya artikel `is_published = true` yang tampil. Draft → `article.not_found`.

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/articles` | Daftar artikel (paginated) |
| GET | `/articles/{slug}` | Detail + catat view (throttle per IP) |

---

## 1. Daftar

`GET /api/v1/articles`

| Query | Keterangan |
| --- | --- |
| `category` | Salah satu kategori di bawah |
| `search` | max 100 |
| `featured` | boolean (`1`/`true` = hanya featured) |
| `page`, `per_page` | default **10**, max 100 |

### Kategori valid

`Bisnis`, `Edukasi`, `Informasi`, `Keuangan`, `Komunitas`, `Regulasi & Kebijakan`, `Simpan Pinjam`, `Teknologi`, `Tips Koperasi`, `Lainnya`

**200** — `data.articles[]` + `meta.pagination` + `links`.

```json
{
  "data": {
    "articles": [
      {
        "id": 1,
        "title": "Cara Mengembangkan Koperasi Digital",
        "slug": "cara-mengembangkan-koperasi-digital",
        "excerpt": "...",
        "category": "Tips Koperasi",
        "featured_image": "https://...",
        "author": { "id": 1, "name": "Penulis Artikel" },
        "views": 5,
        "reading_time": 2,
        "is_featured": true,
        "published_at": "2026-07-20T08:00:00.000000Z",
        "published_at_human": "..."
      }
    ]
  }
}
```

List **tanpa** field `content`.

| HTTP | `code` |
| --- | --- |
| 422 | `validation_failed` (kategori tidak valid, dll.) |

---

## 2. Detail

`GET /api/v1/articles/{slug}`

**200** — field list + `content`, `formatted_published_date`.

View counter naik **sekali per IP** (request ulang dari IP yang sama tidak menambah `views` lagi dalam jendela throttle).

| HTTP | `code` |
| --- | --- |
| 404 | `article.not_found` |

---

## Ringkasan `code`

| `code` | HTTP | Kapan |
| --- | --- | --- |
| `article.not_found` | 404 | Slug tidak ada / belum publish |
| `validation_failed` | 422 | Filter list invalid |
| `too_many_requests` | 429 | Rate limit API |

---

## Catatan client

1. Path relatif terhadap `/api/v1`.
2. Tidak perlu Bearer token.
3. `published_at` = ISO `Z`; gunakan `slug` untuk navigasi detail.
4. Branch error lewat `code`, bukan teks `message`.
