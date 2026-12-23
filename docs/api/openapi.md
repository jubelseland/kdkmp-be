# OpenAPI (Scramble)

Spec OpenAPI 3.1 dibuat otomatis dari kode oleh [Scramble](https://scramble.dedoc.co). Tidak ada berkas spec yang diedit manual.

## Membaca dan mencoba

| Alamat | Isi |
| --- | --- |
| `/docs/api` | Halaman dokumentasi interaktif (Try It) |
| `/docs/api.json` | Spec mentah, untuk diimpor ke Postman/Bruno atau pembuat tipe TypeScript |

Cakupan: seluruh `/api/v1`. Alias `/api` serta webhook BTN dan SIMKOPDES tidak disertakan.

Untuk mencoba endpoint terproteksi, panggil `POST /auth/login`, lalu isi token pada kolom autentikasi Bearer.

Menyimpan spec ke berkas:

```bash
php artisan scramble:export --path=openapi.json
```

## Akses

| Variabel | Keterangan |
| --- | --- |
| `API_DOCS_ENABLED` | Kosong: aktif hanya di `local`. `true` untuk mengaktifkan di server |
| `API_DOCS_USERNAME` | Wajib di luar `local` |
| `API_DOCS_PASSWORD` | Wajib di luar `local`; pakai password panjang dan acak |

- Di luar `local`, tanpa ketiganya halaman merespons `404`.
- Pada `APP_ENV=production` tombol Try It disembunyikan.
- Halaman hanya untuk dibagikan lewat HTTPS; dibatasi 60 permintaan per menit.
- Try It mengirim permintaan sungguhan ke server tersebut. Jangan pakai akun produksi untuk percobaan.
- Setelah mengubah env di server, jalankan ulang `php artisan config:cache`.

Opsional di server, agar spec tidak dianalisis ulang setiap dibuka: jalankan `php artisan scramble:cache` setiap selesai deploy (`php artisan scramble:clear` untuk menghapus).

Halaman memuat Stoplight Elements dari `cdn.jsdelivr.net`. Bila server mengisi `CSP_DIRECTIVES`, pastikan domain itu diizinkan pada `script-src` dan `style-src`.

## Cara memperbarui

Perubahan berikut ikut otomatis:

| Yang diubah | Yang ikut berubah di spec |
| --- | --- |
| Route di `routes/api_v1.php` | Path, method, autentikasi, rate limit, header `Idempotency-Key` |
| Form Request | Parameter query dan body |
| API Resource | Bentuk `data` |
| Exception domain dan `notFoundResponse()` / `errorResponse()` | Daftar `code` per status |
| Docblock method controller | Judul dan deskripsi endpoint |

Agar tetap terbaca:

- Beri `@mixin \App\Models\NamaModel` pada resource yang membungkus model.
- Resource yang membungkus array perlu `/** @var array{...} */` di atas tiap key (contoh: `CooperativeInformationResource`).
- Balas lewat method trait `ApiResponse`. Method sukses baru harus ditambahkan di `app/Support/ApiDocs/ApiResponseTypeExtension.php`.
- Tulis status dan `code` error sebagai nilai literal; nilai yang dirakit saat runtime tidak terbaca.
- Teks pengantar ada di `resources/api-docs/introduction.txt`.

Sebelum merge:

```bash
php artisan scramble:analyze
php artisan test --compact tests/Feature/ApiDocumentationTest.php tests/Feature/ApiDocumentationAccessTest.php
```

Analisis spec membaca struktur tabel, jadi database harus tersedia dan sudah termigrasi.

## Keterbatasan

- Field yang tipenya tidak dapat disimpulkan ditampilkan sebagai `string`. Bila meragukan, cocokkan dengan respons nyata.
- Daftar `code` berasal dari penelusuran statis, sehingga dapat memuat cabang yang jarang terjadi atau melewatkan `code` yang dibentuk secara dinamis.
- Test memeriksa struktur spec dan kecocokan dengan route, bukan memvalidasi respons nyata terhadap skema.

Setelah memperbarui Scramble, bandingkan `resources/views/vendor/scramble/docs.blade.php` dengan view bawaan paket.
