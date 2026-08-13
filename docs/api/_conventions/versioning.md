# API Versioning

## Ringkasan

| Prefix | Status | Idempotency mutasi finansial | Catatan |
| --- | --- | --- | --- |
| `/api/v1` | **Kanonik** | **Wajib** (`Idempotency-Key`) | Pakai untuk semua integrasi baru |
| `/api` | Legacy (deprecated) | Opsional | Masih alias ke kontrak yang sama |

Webhook eksternal **tidak** diduplikasi ke `/api/v1`:

- BTN SNAP: `POST /api/snap/v1/transfer-va/payment`
- SIMKOPDES inbound: `POST /api/technology-provider-member/...`

## Header deprecation (legacy `/api`)

Respons dari alias legacy menyertakan:

```http
Deprecation: true
Link: </api/v1>; rel="successor-version"
```

Respons `/api/v1` **tidak** mengirim header tersebut.

## Migrasi client

1. Ganti base URL dari `/api` → `/api/v1`.
2. Pastikan mutasi finansial mengirim `Idempotency-Key` (lihat [idempotency.md](./idempotency.md)).
3. Pastikan parser pagination memakai `meta.pagination` + `links`.
4. Pastikan error handling memakai field `code`.

## Kompatibilitas

Selama masa transisi:

- Path relatif setelah prefix sama (`/api/v1/savings/deposit` ≡ `/api/savings/deposit`).
- Bentuk envelope sukses/gagal sama.
- Perbedaan utama: kebijakan idempotency + header deprecation di legacy.

Breaking change berikutnya akan lewat versioning baru (`/api/v2`) atau masa kompatibilitas yang diumumkan di changelog.
