# Satu repo, dua aplikasi

Repo ini melayani dua aplikasi dari satu kode:

| Aplikasi | `APP_BRAND` | Remote | Deploy |
|---|---|---|---|
| SIMERAHPUTIH (koperasi desa, multi-tenant) | kosong | `gitlab` | push `dev` → server dev, push `main` → production |
| DIGIKOP KORPRI BANTEN (koperasi pegawai) | `digikop` | `origin` (GitHub) | push `dev` → server dev; production ditunda |

## Wajib diperhatikan

- Push ke `origin dev`, `gitlab dev`, atau `gitlab main` **langsung men-deploy**. Jangan push tanpa izin.
- Jangan push `main` ke GitHub: workflow lama di sana masih bisa membangun dan men-deploy image.
- Semua perubahan dan migrasi akan sampai ke **kedua aplikasi**. Pastikan aman untuk data keduanya.

## Membedakan dua aplikasi

- **Beda tampilan** lewat brand: `config/brand.php`, `App\Support\Brand`.
  - View khusus DIGIKOP: `resources/brands/digikop/views/` (sengaja di luar `resources/views`, jangan dipindahkan).
  - CSS dan JS khusus: `resources/css/brands/digikop/`, `resources/js/brands/digikop/`.
  - Jangan menyalin view ke folder brand bila bedanya hanya warna, teks, atau logo.
  - Warna di view bersama memakai token `brand-*` dan `error-*` (bukan hex), logo lewat `Brand::heroLogo()`. Nilai token diisi di `resources/css/app.css` dan `resources/css/brands/digikop/app.css`; keduanya harus punya token yang sama.
  - View yang punya salinan brand harus diubah di **dua tempat**.
- **Beda fitur** lewat saklar per koperasi, bukan lewat `APP_BRAND`. Fitur khusus koperasi pegawai wajib memeriksa saklar `employee_features_enabled` lewat `App\Services\Employment\EmploymentAccess`; bawaannya mati dan hanya tim ops yang bisa mengubahnya.
- **Panel DIGIKOP** hanya `/koperasi` dan `/ops`; panel lain ditutup lewat `closed_panels` di `config/brand.php`. Menu panel dinas yang masih dipakai muncul di `/ops` lewat `App\Filament\Navigation\PlatformMenu`. Pembagian menu SIMERAHPUTIH tidak berubah.
- **Koperasi pendaftar aplikasi** di DIGIKOP ditentukan server lewat `REGISTRATION_COOPERATIVE_ID`. Di SIMERAHPUTIH dikosongkan, pendaftar memilih koperasinya.
- Tanpa `APP_BRAND`, tampilan dan perilaku SIMERAHPUTIH tidak boleh berubah.

## Deploy

- SIMERAHPUTIH: `.gitlab-ci.yml`, `./Dockerfile`, `docker/nginx.conf`, `docker-compose.yml`.
- DIGIKOP: `.github/workflows/deploy-dev.yml`, `deploy/Dockerfile`, `deploy/nginx.conf`, `deploy/server/`.
- `docker/nginx.conf` dan `deploy/nginx.conf` kembar tapi tidak sama: bila mengubah satu, periksa yang lain.

## Test

- `phpunit.xml` mengunci `APP_BRAND=default`. Test DIGIKOP memakai `Tests\Support\UsesDigikopBrand`.
- Perubahan tampilan atau route harus diuji untuk dua brand.

## Jangan di-commit

`.env` dan cadangannya, kunci/sertifikat, serta dokumen pihak ketiga di `docs/references/`.

## Dokumen DIGIKOP

`docs/kpri-korpri-banten/kebutuhan.md` dan `rancangan.md`.
