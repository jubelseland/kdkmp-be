# Marketplace API

Toko, produk, kategori, produk favorit, keranjang, pesanan (checkout, ongkir, batalkan, konfirmasi terima), dan riwayat belanja kasir toko.

Fondasi: [overview](../_conventions/overview.md) · [error handling](../_conventions/error-handling.md) · [pagination](../_conventions/pagination.md) · [idempotency](../_conventions/idempotency.md)

## Base path

```text
/api/v1
```

## Auth & middleware

Semua endpoint di modul ini: Sanctum + `member.exists`.

| Mutasi | Extra |
| --- | --- |
| Cart store/update/destroy | `throttle:transactions` |
| Favorit store/destroy | `throttle:transactions` |
| Checkout | `throttle:checkout` + idempotency (`Idempotency-Key` wajib di `/api/v1`) |
| Cancel / confirm-delivery | `throttle:transactions` |

## Daftar endpoint

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/stores` | Daftar toko (paginated) |
| GET | `/stores/{id}` | Detail toko |
| GET | `/stores/{id}/products` | Produk per toko (paginated) |
| GET | `/products` | Katalog produk (paginated) |
| GET | `/products/{id\|slug}` | Detail produk |
| GET | `/categories` | Kategori (tanpa pagination) |
| GET | `/categories/{id\|slug}` | Detail kategori |
| GET | `/favorites` | Daftar produk favorit (paginated) |
| POST | `/favorites` | Simpan produk ke favorit |
| DELETE | `/favorites/{productId}` | Hapus produk dari favorit |
| GET | `/cart` | Keranjang (grup per toko) |
| POST | `/cart` | Tambah item |
| PUT/PATCH | `/cart/{cart}` | Ubah qty |
| DELETE | `/cart/{cart}` | Hapus item |
| GET | `/orders` | Daftar pesanan (paginated) |
| GET | `/orders/{id}` | Detail pesanan |
| POST | `/orders/calculate-shipping` | Preview ongkir |
| POST | `/orders/checkout` | Checkout dari keranjang |
| PUT | `/orders/{id}/cancel` | Batalkan |
| PUT | `/orders/{id}/confirm-delivery` | Konfirmasi diterima |
| GET | `/pos-purchases` | Riwayat belanja di kasir toko (paginated) |
| GET | `/pos-purchases/{id}` | Detail belanja kasir beserta item |

Tipe produk/toko umum: `grocery` \| `pharmacy` \| `general`.

---

## 1. Toko

### List

`GET /api/v1/stores`

| Query | Keterangan |
| --- | --- |
| `type` | string atau array: `grocery`, `pharmacy`, `general` |
| `is_active` | boolean (default `true`) |
| `page`, `per_page` | max 100 |

**200** — `data.stores[]` + `meta.pagination` + `links`. Timestamps ISO `Z`.

### Detail

`GET /api/v1/stores/{id}`

| HTTP | `code` |
| --- | --- |
| 404 | `store.not_found` |

### Produk per toko

`GET /api/v1/stores/{id}/products`

| Query | Keterangan |
| --- | --- |
| `is_featured`, `in_stock` | boolean (`in_stock` default `true` jika filter dipakai) |
| `page`, `per_page` | max 100 |

Response: `data.store`, `data.products[]` + pagination. List **tanpa** `purchase_price`.

| HTTP | `code` |
| --- | --- |
| 404 | `store.not_found` |

---

## 2. Produk

### List

`GET /api/v1/products`

| Query | Keterangan |
| --- | --- |
| `store_id`, `category_id` | int |
| `type` | string/array tipe produk |
| `is_featured`, `in_stock` | boolean (`in_stock` default `true` jika diisi filter) |
| `search` | max 255 |
| `sort_by` | `name` \| `price_asc` \| `price_desc` \| `newest` |
| `min_price`, `max_price` | numeric |
| `page`, `per_page` | max 100 |

**200** — `data.products[]` + pagination.  
Field list: `id`, `sku`, `name`, `slug`, `selling_price`, `is_favorited`, `store`, `categories`, `units`, timestamps.  
`is_favorited` (boolean): `true` bila produk ada di favorit akun yang login (lihat [Produk favorit](#7-produk-favorit)). Field ini juga ada di detail produk dan `GET /stores/{id}/products`.  
**Tanpa** `purchase_price` di list.

### Detail

`GET /api/v1/products/{id|slug}`

Termasuk `units[]`. Harga beli (`purchase_price`) **tidak** dikirim ke anggota.

| HTTP | `code` |
| --- | --- |
| 404 | `product.not_found` |

---

## 3. Kategori

### List

`GET /api/v1/categories` — **bukan** paginated.

| Query | Keterangan |
| --- | --- |
| `type` | string/array |
| `parent_id` | kosong/`null` = semua; tidak dikirim = root saja; angka = anak parent tsb |
| `include_children` | boolean |

**200** — `data.categories[]` (ada `children_count` saat di-eager).

### Detail

`GET /api/v1/categories/{id|slug}`

| HTTP | `code` |
| --- | --- |
| 404 | `category.not_found` |

---

## 4. Keranjang

### Lihat

`GET /api/v1/cart?type=grocery` (`type` opsional, string/array)

```json
{
  "data": {
    "cart": [
      {
        "store": { "id": 1, "name": "...", "slug": "...", "store_type": "grocery", "logo": "..." },
        "items": [
          {
            "id": 10,
            "product": { "id": 1, "sku": "...", "name": "...", "type": "grocery", "images": [] },
            "quantity": 2,
            "unit_price": 65000,
            "total_price": 130000,
            "is_available": true,
            "max_quantity": 20,
            "created_at": "...Z"
          }
        ],
        "store_total": 130000
      }
    ],
    "summary": {
      "total_items": 2,
      "total_amount": 130000,
      "total_stores": 1
    }
  }
}
```

### Tambah

`POST /api/v1/cart`

```json
{
  "product_id": 1,
  "quantity": 2,
  "product_unit_id": null
}
```

**201** — `data.cart_item` (`id`, `product` dengan `selling_price`/`effective_price`, `quantity`, `product_unit`, `unit_price`, `total_price`).

### Ubah qty / hapus

`PUT|PATCH /api/v1/cart/{cart}` → `{ "quantity": 3 }`  
`DELETE /api/v1/cart/{cart}` → `data: null`

| HTTP | `code` |
| --- | --- |
| 404 | `order.cart_item_not_found` |
| 404 | `order.product_not_found` |
| 422 | `order.invalid_product_unit` |
| 422 | `order.insufficient_stock` |
| 422 | `order.product_inactive` |
| 422 | `validation_failed` |

---

## 5. Pesanan

### List

`GET /api/v1/orders`

| Query | Nilai |
| --- | --- |
| `status` | `pending` \| `confirmed` \| `processed` \| `on_delivery` \| `delivered` \| `completed` \| `cancelled` |
| `delivery_type` | `pickup` \| `delivery` |
| `type` | `grocery` \| `pharmacy` \| `general` |
| `start_date`, `end_date` | `Y-m-d` |
| `search` | Maks. 100 karakter. Dicocokkan ke nomor pesanan, nama produk, nama metode bayar, dan nominal total |
| `page`, `per_page` | |

`search` berupa nominal (`130000`, `130.000`, `Rp 130.000`, `Rp 130.000,00`) dicocokkan sebagian ke `total_amount`, jadi `130` juga menemukan `21300`. Kata kunci yang mengandung huruf, mis. `qris` atau `T303`, tidak dianggap nominal. Pencarian berjalan di server untuk semua halaman, dan `meta.pagination` mengikuti hasil pencarian.

**200** — `data.orders[]` + pagination.  
Field: `id`, `order_number`, `checkout_group`, `status`, `delivery_type`, `total_amount`, `product_types`, `items_summary`, `order_date` (`Y-m-d`), `created_at` (`Z`).

`items_summary`: dua nama produk pertama (tanpa duplikat), lalu `+N` untuk sisanya, mis. `"Beras Premium, Minyak Sania +2"`. `null` bila pesanan tanpa item.

### Detail

`GET /api/v1/orders/{id}`

Termasuk `checkout_group`, `subtotal`, `stores[]` (grup item per toko), `payment_method`, `cancellation_reason`, timestamps.

Admin dapat menolak pesanan `pending` (mis. bukti transfer tidak valid) atau `confirmed` (pesanan lunas yang dibatalkan, dana dikembalikan manual): status menjadi `cancelled` dan alasannya ada di `cancellation_reason`. Pada pembayaran gabungan non-tunai, seluruh `checkout_group` ikut ditolak. Belum ada notifikasi ke anggota, jadi muat ulang daftar pesanan.

| HTTP | `code` |
| --- | --- |
| 404 | `order.not_found` |

### Hitung ongkir

`POST /api/v1/orders/calculate-shipping`

Ongkir dihitung dari **jarak GPS** (toko → alamat/koordinat tujuan), ditambah **biaya berat** jika melebihi threshold koperasi, dengan **biaya minimal** untuk jarak dekat. Detail tarif diatur per koperasi di admin.

```json
{
  "store_id": 1,
  "delivery_address_id": 5,
  "total_weight": 2.5,
  "cart_item_ids": [10, 11]
}
```

Alternatif koordinat (tanpa alamat): `destination_latitude` + `destination_longitude` (wajib berpasangan jika tanpa `delivery_address_id`).

**200**

```json
{
  "data": {
    "distance": 3.2,
    "base_fee": 5000,
    "weight_fee": 1000,
    "total_fee": 6000,
    "breakdown": {},
    "formatted": {
      "distance": "3,20 km",
      "base_fee": "Rp 5.000",
      "weight_fee": "Rp 1.000",
      "total_fee": "Rp 6.000"
    }
  }
}
```

| HTTP | `code` |
| --- | --- |
| 404 | `order.delivery_address_not_found` |
| 422 | `order.address_coordinates_missing` |
| 422 | `order.delivery_unavailable` (toko tanpa koordinat / ongkir belum diatur) |
| 422 | `validation_failed` |

### Checkout

`POST /api/v1/orders/checkout`  
Header: `Idempotency-Key` (wajib di v1)  
Body JSON atau multipart.

```json
{
  "type": "grocery",
  "delivery_type": "delivery",
  "delivery_address_id": 5,
  "payment_method_id": 2,
  "order_notes": "Tolong packing rapi"
}
```

| Field | Catatan |
| --- | --- |
| `type` | Opsional — filter item keranjang yang di-checkout |
| `delivery_type` | `pickup` \| `delivery` |
| `delivery_address_id` | Wajib jika `delivery`; alamat harus punya koordinat |
| `prescription_file` | Opsional; jpg/png/pdf max 5MB (farmasi) |
| `transfer_proof` | Opsional; jpg/png/pdf max 5MB |
| `payment_pin` | PIN pembayaran 6 angka. **Wajib** bila `payment_method_id` adalah metode saldo simpanan |
| `saving_account_id` | Rekening simpanan yang dipotong. Boleh dikosongkan bila hanya satu rekening yang bisa menutup total |

Satu checkout menghasilkan **satu pesanan per toko** (ongkir, status, dan kurir masing-masing). Semua pesanan itu berbagi `checkout_group`. Response berisi `data.orders[]` dan `data.total_payable` (jumlah yang harus dibayar); field pesanan di level `data` adalah pesanan pertama. Panggil `calculate-shipping` sekali per toko.

Pembayaran otomatis memakai **satu VA** senilai `total_payable`. Lunas mengonfirmasi semua pesanan; VA kedaluwarsa membatalkan semuanya. Untuk pembayaran non-tunai (VA, transfer, QRIS), selama pembayaran gabungan belum diverifikasi (semua pesanan masih `pending`), membatalkan satu pesanan lewat `PUT /orders/{id}/cancel` ikut membatalkan seluruh pesanan dalam `checkout_group` itu, jadi beri peringatan sebelum membatalkan dan muat ulang daftar pesanan sesudahnya. Untuk pembayaran tunai, hanya pesanan yang dipilih yang batal. Setelah lunas (`confirmed`), anggota tidak bisa membatalkan.

#### Bayar dengan saldo simpanan

Metode saldo simpanan tidak muncul di daftar metode pembayaran. Ambil `payment_method.id` dan rekening yang bisa dipakai dari `GET /savings/usable-balance` ([savings](../savings/README.md)); anggota mengatur PIN lewat `/member/payment-pin` ([member](../member/README.md)).

- Hanya untuk **anggota aktif**; pelanggan umum ditolak (`order.saving_balance_member_only`).
- Seluruh `total_payable` (semua pesanan checkout) dipotong dari **satu rekening**; tidak ada pembayaran terpecah. Bila lebih dari satu rekening bisa menutup total dan `saving_account_id` kosong: `saving_balance.account_required`.
- PIN diperiksa lebih dulu. Lima kali salah mengunci PIN 30 menit (`423 payment_pin.locked`); hitungan salah tetap tersimpan walau checkout gagal.
- Pemotongan dan pembuatan pesanan satu kesatuan: stok atau saldo kurang membatalkan keduanya. Pesanan langsung berstatus `confirmed` (sudah lunas), tanpa VA; response `201` dengan pesan "Pesanan berhasil dibayar dengan saldo simpanan".
- Pesanan batal atau ditolak admin: saldo otomatis kembali ke rekening asal. Anggota tetap tidak bisa membatalkan sendiri pesanan `confirmed`.
- `payment_pin` tidak ikut dihitung dalam sidik jari `Idempotency-Key`, dan tidak pernah disimpan.

| HTTP | `code` |
| --- | --- |
| 422 | `payment_pin.required` / `payment_pin.not_set` / `payment_pin.invalid` (`errors.remaining_attempts`) |
| 423 | `payment_pin.locked` (`errors.locked_until`) |
| 422 | `order.saving_balance_member_only` |
| 422 | `saving_balance.insufficient` / `saving_balance.no_usable_account` |
| 422 | `saving_balance.account_required` / `saving_balance.account_not_allowed` |

Ongkir, biaya admin, dan diskon **dihitung server**. Nilai `delivery_fee`, `admin_fee`, dan `discount` dari client diabaikan.

**201** — body order (mirip detail) + opsional `payment` untuk VA.  
Pesan VA: “Pesanan berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.” — lihat [payment/gateway.md](../payment/gateway.md).

| HTTP | `code` |
| --- | --- |
| 422 | `order.cart_empty` |
| 422 | `order.prescription_required` |
| 422 | `order.checkout_validation_failed` (+ `errors` detail) |
| 422 | `order.delivery_address_required` |
| 422 | `order.address_coordinates_missing` |
| 422 | `order.delivery_unavailable` |
| 404 | `order.delivery_address_not_found` |
| 404 | `order.payment_method_not_found` |
| 422 | `order.operation_failed` |
| 422 | `idempotency_key_required` |
| 422 | `validation_failed` |

### Batalkan

`PUT /api/v1/orders/{id}/cancel`

```json
{ "cancellation_reason": "Berubah pikiran" }
```

`cancellation_reason` opsional (default: “Dibatalkan oleh anggota”).  
Hanya status `pending`; stok dikembalikan. Pesanan `confirmed` (sudah lunas) dibalas `422` `order.cannot_cancel`: arahkan anggota menghubungi admin koperasi.

**200** — `data`: `id`, `order_number`, `status: cancelled`, `cancellation_reason` (tanpa `completed_date`).

| HTTP | `code` |
| --- | --- |
| 404 | `order.not_found` |
| 422 | `order.cannot_cancel` |

### Konfirmasi terima

`PUT /api/v1/orders/{id}/confirm-delivery`

Dari `delivered` → `completed` dengan `completed_date` = `Y-m-d`.  
Jika sudah `completed`: **200 idempotent** (tanggal tidak diubah ulang).

Bila anggota tidak mengonfirmasi, pesanan `delivered` selesai otomatis setelah 24 jam sejak sampai (diproses tiap pukul 01.00).

| HTTP | `code` |
| --- | --- |
| 404 | `order.not_found` |
| 422 | `order.cannot_confirm_delivery` |

---

## 6. Belanja di kasir toko (POS)

Riwayat belanja anggota di kasir toko (offline), pelengkap `/orders` (online). Cocok untuk tab "Offline" di riwayat belanja.

Syarat: `phone.verified` + `member.exists` (termasuk kasir menautkan anggota saat transaksi). Hanya belanja atas nama member yang login; pembeli umum tidak tampil. Transaksi `cancelled` tidak tampil.

### List

`GET /api/v1/pos-purchases`

| Query | Nilai |
| --- | --- |
| `status` | `completed` \| `refunded` |
| `start_date`, `end_date` | `Y-m-d` (`end_date` ≥ `start_date`) |
| `page`, `per_page` | default 15, max 100 |

**200** — `data.purchases[]` + `meta.pagination` + `links`, urut tanggal terbaru.

| Field | Keterangan |
| --- | --- |
| `id`, `transaction_number` | Nomor struk |
| `status`, `status_label` | `completed`→Selesai, `refunded`→Dikembalikan |
| `total_amount`, `items_count` | |
| `store` | `{ id, name }` |
| `payment_method` | `{ id, name }` |
| `receivable` | `null` bila bukan kredit; bila kredit: `status` (`open` \| `overdue` \| `paid` \| …), `status_label`, `amount`, `paid_amount`, `outstanding_amount`, `due_date` |
| `transaction_date` | `Y-m-d` |
| `created_at` | ISO `Z` |

`overdue` dihitung saat dibaca (tagihan terbuka yang lewat `due_date`), bukan status tersimpan.

### Detail

`GET /api/v1/pos-purchases/{id}`

Field daftar ditambah `subtotal`, `discount_percentage`, `discount_amount`, `tax_amount`, `cash_received`, `change_amount`, dan `items[]`:
`id`, `product_id`, `product_name`, `sku`, `image` (URL atau `null`), `unit_label`, `quantity`, `unit_price`, `discount_per_item`, `subtotal`.

Nama produk, SKU, dan harga adalah snapshot saat transaksi. HPP, laba, kasir, dan shift tidak ditampilkan.

| HTTP | `code` |
| --- | --- |
| 404 | `pos_purchase.not_found` (bukan milik member, atau sudah dibatalkan) |
| 422 | `validation_failed` (filter daftar tidak valid) |

---

## 7. Produk favorit

Produk yang disimpan akun pembeli untuk dilihat lagi nanti. Terbuka juga bagi pelanggan umum (bukan anggota). Favorit tersimpan per akun dan hanya mencakup produk aktif di koperasi akun tersebut.

### List

`GET /api/v1/favorites`

| Query | Keterangan |
| --- | --- |
| `page`, `per_page` | default 15, max 100 |

**200** — `data.products[]` (bentuk sama dengan `GET /products`, `is_favorited` selalu `true`) + `meta.pagination` + `links`, urut terakhir difavoritkan lebih dulu. Produk yang sudah nonaktif tidak ikut tampil; bila diaktifkan lagi, produk muncul kembali.

### Simpan

`POST /api/v1/favorites`

```json
{ "product_id": 1 }
```

**201** — produk baru masuk favorit. **200** — sudah ada di favorit (aman dipanggil ulang).

```json
{ "data": { "product_id": 1, "is_favorited": true } }
```

| HTTP | `code` |
| --- | --- |
| 404 | `product.not_found` (tidak ada, nonaktif, atau milik koperasi lain) |
| 422 | `validation_failed` |

### Hapus

`DELETE /api/v1/favorites/{productId}`

**200** — `data: { "product_id": 1, "is_favorited": false }`. Aman dipanggil ulang walau produk tidak ada di favorit.

---
## Ringkasan `code`

| `code` | HTTP | Kapan |
| --- | --- | --- |
| `store.not_found` | 404 | Toko tidak ada |
| `product.not_found` | 404 | Produk tidak ada |
| `category.not_found` | 404 | Kategori tidak ada |
| `order.not_found` | 404 | Pesanan tidak ada / bukan milik member |
| `pos_purchase.not_found` | 404 | Belanja kasir tidak ada / bukan milik member / dibatalkan |
| `order.cart_item_not_found` | 404 | Item keranjang tidak ada |
| `order.product_not_found` | 404 | Produk saat add cart |
| `order.payment_method_not_found` | 404 | Metode bayar tidak valid |
| `order.saving_balance_member_only` | 422 | Saldo simpanan hanya untuk anggota aktif |
| `payment_pin.*` / `saving_balance.*` | 422/423 | PIN dan saldo simpanan (lihat Checkout) |
| `order.delivery_address_not_found` | 404 | Alamat tidak valid |
| `order.cart_empty` | 422 | Keranjang kosong / filter kosong |
| `order.insufficient_stock` | 422 | Stok tidak cukup |
| `order.invalid_product_unit` | 422 | Unit tidak cocok |
| `order.product_inactive` | 422 | Produk nonaktif |
| `order.prescription_required` | 422 | Resep wajib (farmasi) |
| `order.checkout_validation_failed` | 422 | Validasi checkout (lihat `errors`) |
| `order.delivery_address_required` | 422 | Alamat wajib untuk delivery |
| `order.address_coordinates_missing` | 422 | Alamat tanpa koordinat |
| `order.delivery_unavailable` | 422 | Ongkir tidak bisa dihitung; tawarkan ambil di toko |
| `order.cannot_cancel` | 422 | Status tidak bisa dibatalkan |
| `order.cannot_confirm_delivery` | 422 | Bukan status `delivered` |
| `order.operation_failed` | 422 | Gagal bisnis / gateway |
| `member_not_found` | 404 | Belum punya member |
| `validation_failed` | 422 | Form Request |
| `idempotency_key_required` | 422 | Checkout v1 tanpa key |
| `idempotency_key_conflict` | 409 | Key sama, payload beda |
| `too_many_requests` | 429 | Throttle |

---

## Alur client (ringkas)

1. Browse `stores` / `products` / `categories`.
2. Isi `cart` (opsional `product_unit_id` untuk multi-unit).
3. Jika delivery: `calculate-shipping` → tampilkan `total_fee` sebagai perkiraan ongkir (checkout menghitung ulang di server).
4. `POST /orders/checkout` + `Idempotency-Key`; poll VA bila ada `data.payment`.
5. Pantau `orders`; batalkan jika masih boleh; konfirmasi saat `delivered`.

## Multi-unit produk

- List/detail produk mengekspos `units[]` (label, harga, `conversion_factor`, default).
- `POST /cart` menerima `product_unit_id` opsional; stok divalidasi dalam satuan dasar.
- Item keranjang & order detail menyertakan snapshot `product_unit` / label unit.
- Produk single-unit lama tetap jalan tanpa `product_unit_id`.

## Catatan client

1. Path relatif terhadap `/api/v1`.
2. `order_date` / `completed_date` = `Y-m-d`; timestamps = ISO `Z`.
3. Checkout di v1 **wajib** `Idempotency-Key`.
4. Branch error lewat `code`, bukan teks `message`.
