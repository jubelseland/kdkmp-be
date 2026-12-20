# Bayar dengan Saldo Simpanan — Panduan FE

Anggota bisa membayar pesanan marketplace dengan saldo simpanannya, dikonfirmasi dengan **PIN pembayaran** 6 angka. Dokumen ini merangkum yang perlu dibangun FE (mobile/web anggota). Rujukan per endpoint ada di [member](../member/README.md), [savings](../savings/README.md), dan [marketplace](../marketplace/README.md).

Kasir POS memakai fitur yang sama lewat panel admin (Livewire), jadi **tidak ada perubahan API untuk POS**.

Path relatif terhadap `/api/v1`. Semua endpoint butuh Sanctum, nomor HP terverifikasi, dan data anggota aktif.

---

## 1. Ringkasan alur

```
Lihat apakah fitur aktif      GET  /savings/usable-balance
        │  enabled=false → sembunyikan opsi "Saldo simpanan"
        ▼
Cek PIN                       GET  /member/payment-pin
        │  has_pin=false → arahkan ke layar Atur PIN
        ▼
Checkout                      POST /orders/checkout
        │  payment_method_id = payment_method.id dari usable-balance
        │  payment_pin       = PIN 6 angka
        ▼
201 → semua pesanan langsung status "confirmed" (sudah lunas, tanpa VA)
```

Metode **Saldo simpanan tidak muncul** di `GET /payment-methods`. Satu-satunya sumber `payment_method_id`-nya adalah `GET /savings/usable-balance`.

---

## 2. Endpoint yang dipakai

### 2.1 Saldo yang bisa dipakai

`GET /savings/usable-balance`

```json
{
  "data": {
    "enabled": true,
    "payment_method": { "id": 3, "name": "Saldo Simpanan", "scope": "voluntary", "scope_label": "Hanya Simpanan Sukarela" },
    "total_usable": 150000,
    "accounts": [
      {
        "id": 10,
        "account_number": "ACC-001",
        "saving_type": { "id": 2, "name": "Simpanan Sukarela", "code": "SUKARELA" },
        "balance": 200000,
        "reserved_amount": 50000,
        "usable_amount": 150000
      }
    ]
  }
}
```

| Field | Pakai untuk |
| --- | --- |
| `enabled` | `false` → jangan tampilkan opsi bayar saldo simpanan. `payment_method` `null`, `accounts` kosong |
| `payment_method.id` | Dikirim sebagai `payment_method_id` saat checkout |
| `accounts[].usable_amount` | Batas bayar per rekening. Ini **bukan** `balance`: dikurangi penarikan yang masih menunggu (`reserved_amount`) |
| `total_usable` | Jumlah semua rekening. **Jangan** dipakai sebagai kecukupan saldo: satu checkout hanya memotong **satu** rekening |

Ambil ulang data ini setiap kali membuka layar bayar; saldo bisa berubah.

### 2.2 PIN pembayaran

| Method | Path | Fungsi |
| --- | --- | --- |
| GET | `/member/payment-pin` | Status PIN |
| POST | `/member/payment-pin` | Atur PIN pertama kali (**201**) |
| PUT | `/member/payment-pin` | Ubah PIN |
| POST | `/member/payment-pin/reset/send-otp` | Kirim kode reset ke WhatsApp |
| POST | `/member/payment-pin/reset` | Atur PIN baru dengan kode WhatsApp |

**Status** (juga dikembalikan oleh POST/PUT/reset):

```json
{ "data": { "has_pin": true, "is_locked": false, "locked_until": null, "remaining_attempts": 5, "set_at": "2026-12-20T14:00:00.000000Z" } }
```

`remaining_attempts` `null` bila belum punya PIN atau sedang terkunci. Hash PIN tidak pernah dikirim.

**Atur PIN** — body:

```json
{ "pin": "482915", "pin_confirmation": "482915", "password": "password-akun" }
```

`password` adalah password akun (bukan PIN). Layar atur PIN harus memintanya.

**Ubah PIN** — body: `{ "current_pin": "...", "pin": "...", "pin_confirmation": "..." }`. PIN lama yang salah ikut dihitung sebagai percobaan salah.

**Reset (lupa PIN)**:

1. `POST /member/payment-pin/reset/send-otp` (tanpa body) → kode 6 angka dikirim ke WhatsApp.
2. `POST /member/payment-pin/reset` dengan `{ "code": "123456", "pin": "...", "pin_confirmation": "..." }`.

Kode berlaku 10 menit dan sekali pakai; 5 kali salah membatalkannya. Jeda kirim ulang 60 detik, maksimal 5 kali per jam (`429`). Reset berlaku juga saat PIN terkunci dan langsung membuka kuncinya.

**Aturan PIN** (validasi di client sebaiknya cukup 6 digit angka; sisanya divalidasi server):

- Tepat 6 angka.
- Ditolak (`payment_pin.weak`): semua angka sama (`111111`), berurutan naik/turun (`123456`, `654321`), dan PIN umum (`121212`, `112233`, `123123`, `123321`, `102030`, `696969`).

### 2.3 Checkout

`POST /orders/checkout` · header `Idempotency-Key` wajib · JSON atau multipart.

```json
{
  "delivery_type": "pickup",
  "payment_method_id": 3,
  "payment_pin": "482915",
  "saving_account_id": 10
}
```

| Field | Catatan |
| --- | --- |
| `payment_method_id` | `payment_method.id` dari §2.1 |
| `payment_pin` | Wajib untuk metode ini; string 6 angka |
| `saving_account_id` | Opsional. Kosongkan bila hanya satu rekening yang bisa menutup total. Wajib dipilih bila **lebih dari satu** rekening bisa menutup total (`saving_balance.account_required`) |

Field lain (`type`, `delivery_type`, `delivery_address_id`, dll.) sama seperti checkout biasa.

**201** — sama dengan checkout biasa, dengan perbedaan:

- `message`: "Pesanan berhasil dibayar dengan saldo simpanan".
- Setiap pesanan di `data.orders[]` berstatus **`confirmed`** (sudah lunas). Tidak ada objek `payment` / VA.
- `data.total_payable` = jumlah yang dipotong, dari **satu rekening** untuk seluruh pesanan checkout (satu pesanan per toko).

Tidak ada pembayaran terpecah (sebagian saldo, sebagian metode lain).

---

## 3. Layar dan state yang perlu dibangun

| Situasi | Tampilan |
| --- | --- |
| `enabled: false` | Opsi tidak ditampilkan |
| `accounts` kosong atau semua `usable_amount` < total | Opsi tampil nonaktif dengan keterangan saldo tidak cukup |
| `has_pin: false` | Opsi aktif, tetapi saat dipilih arahkan ke layar **Atur PIN** dulu |
| `is_locked: true` | Tampilkan "PIN terkunci sampai {`locked_until`}" dan tawarkan **Lupa PIN** |
| Satu rekening menutup total | Tidak perlu pemilih rekening; tampilkan nama rekening dan saldonya |
| Beberapa rekening menutup total | Pemilih rekening wajib; kirim `saving_account_id` |
| Input PIN | Kolom bertopeng, keypad numerik, 6 digit, kirim otomatis atau lewat tombol **Bayar** |
| Pengguna bukan anggota aktif | Opsi disembunyikan (server menolak dengan `order.saving_balance_member_only`) |

Pesanan lunas berbayar saldo tidak bisa dibatalkan anggota sendiri (`order.cannot_cancel`: arahkan menghubungi admin koperasi), sama seperti pesanan lunas lain.

---

## 4. Idempotency — wajib dibaca

Respons **4xx disimpan dan diputar ulang** untuk `Idempotency-Key` yang sama (lihat [idempotency](../_conventions/idempotency.md)). Akibatnya:

- Setelah checkout gagal karena PIN salah, saldo kurang, dsb., kirim percobaan berikutnya dengan **`Idempotency-Key` baru**. Memakai key lama akan mengembalikan error yang sama (header `Idempotency-Replayed: true`) walau PIN sudah dikoreksi.
- Pakai key yang **sama** hanya untuk mengulang permintaan yang sama karena jaringan putus (tidak ada respons), supaya tidak terpotong dua kali.
- `payment_pin` sengaja tidak ikut dihitung dalam sidik jari permintaan, dan tidak pernah disimpan server.

---

## 5. Error

Semua error berbentuk `{ "success": false, "message": "...", "code": "...", "errors": {...} }`. Cabangkan lewat `code`, bukan `message`.

### PIN

| HTTP | `code` | Tindakan FE |
| --- | --- | --- |
| 422 | `payment_pin.required` | PIN belum diisi |
| 422 | `payment_pin.not_set` | Arahkan ke Atur PIN |
| 422 | `payment_pin.invalid` | Tampilkan sisa percobaan dari `errors.remaining_attempts`; kosongkan input |
| 423 | `payment_pin.locked` | Tampilkan `errors.locked_until` (ISO `Z`, konversi ke zona pengguna); tawarkan Lupa PIN |
| 422 | `payment_pin.weak` | PIN terlalu mudah; minta PIN lain |
| 422 | `payment_pin.invalid_password` | Password akun salah (Atur PIN) |
| 422 | `payment_pin.already_set` | Sudah punya PIN; pakai Ubah PIN |
| 422 | `payment_pin.same_as_current` | PIN baru sama dengan lama |
| 422 | `validation_failed` | Format atau konfirmasi tidak valid (`errors.pin`, dll.) |
| 429 | `too_many_requests` | Terlalu sering meminta kode reset |
| 422 | `auth.otp_invalid` / `auth.reset_token_expired` | Kode reset salah atau kedaluwarsa; minta kode baru |
| 422 | `auth.phone_missing` | Nomor HP belum terverifikasi |

Lima kali salah PIN (di checkout, Ubah PIN, atau gabungannya) mengunci 30 menit. Hitungan salah tetap tersimpan walau checkout gagal karena alasan lain.

### Pembayaran

| HTTP | `code` | Tindakan FE |
| --- | --- | --- |
| 422 | `saving_balance.insufficient` | Saldo yang bisa dipakai kurang; muat ulang `usable-balance` |
| 422 | `saving_balance.no_usable_account` | Tidak ada rekening yang boleh dipakai |
| 422 | `saving_balance.account_required` | Minta pengguna memilih rekening |
| 422 | `saving_balance.account_not_allowed` | Rekening tidak bisa dipakai; muat ulang daftar |
| 422 | `order.saving_balance_member_only` | Hanya anggota aktif |
| 404 | `order.payment_method_not_found` | Metode tidak aktif atau tidak berlaku untuk marketplace; muat ulang `usable-balance` |

Kegagalan checkout bersifat **atomik**: saldo kurang atau stok kurang membatalkan pembuatan pesanan dan pemotongan sekaligus. Keranjang tetap utuh.

---

## 6. Setelah pembayaran

- **Pembatalan/penolakan oleh admin:** saldo otomatis kembali ke rekening asal. FE cukup memuat ulang `usable-balance` / `savings/accounts`; tidak ada endpoint refund.
- **Riwayat simpanan** (`GET /savings/transactions`, dan sumber simpanan di `GET /reports/transactions`): pembayaran muncul sebagai transaksi `penarikan`, pengembaliannya sebagai `sukarela`, keduanya `confirmed`. Teks `description`-nya sudah bersih dari penanda teknis jurnal (server membuangnya), mis. "Pembayaran pesanan ORD2026..." dan "Pengembalian pesanan ORD2026... dibatalkan".
- **Detail pesanan:** nama metode bayar tampil sebagai nama metode yang dikonfigurasi koperasi (mis. "Saldo Simpanan").
- Akun anggota yang belum punya PIN tidak terpengaruh; fitur ini opsional per koperasi dan bisa dimatikan admin (`enabled: false`).

---

## 7. Contoh urutan permintaan

```
GET  /savings/usable-balance                  → enabled, payment_method.id = 3, accounts[0].usable_amount = 150000
GET  /member/payment-pin                      → has_pin = true, is_locked = false
POST /orders/checkout  (Idempotency-Key: A)   → 422 payment_pin.invalid, remaining_attempts = 4
POST /orders/checkout  (Idempotency-Key: B)   → 201, orders[].status = "confirmed"      ← key baru
```

---

## 8. Daftar uji untuk FE

- [ ] Opsi tersembunyi saat `enabled: false`, dan tampil saat aktif.
- [ ] Belum punya PIN → diarahkan ke Atur PIN, lalu kembali ke checkout.
- [ ] PIN salah → sisa percobaan tampil, input dikosongkan, key idempotency baru dipakai pada percobaan berikut.
- [ ] 5 kali salah → pesan terkunci dengan jam buka; Lupa PIN berfungsi.
- [ ] Beberapa rekening cukup → pemilih rekening wajib.
- [ ] Saldo kurang → pesan jelas, keranjang tetap utuh.
- [ ] Pesanan hasil checkout langsung berstatus `confirmed` dan tidak menampilkan layar VA.
- [ ] Riwayat simpanan menampilkan "Pembayaran pesanan ..." dan "Pengembalian pesanan ..." tanpa teks dalam kurung siku.
- [ ] Saldo di layar simpanan kembali bertambah setelah admin membatalkan pesanan.
