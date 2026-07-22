# Bruno Collection — KDMP API

Collection untuk uji manual API sebelum / bersama integrasi FE.

**Kontrak kanonik:** `/api/v1` — lihat [docs/api/README.md](../docs/api/README.md).

## Prasyarat

1. Backend jalan (`php artisan serve` atau virtual host Laragon).
2. [Bruno](https://www.usebruno.com/) terpasang (v3+).
3. Database & user test tersedia (seed atau manual).

## Buka collection

1. Bruno → **Open Collection**
2. Pilih folder ini: `bruno/` (root repo KDMP)

## Environment

| File | Dipakai untuk |
| --- | --- |
| `environments/Environment Local.yml` | Lokal — `base_url` = `http://127.0.0.1:8000/api/v1` |
| `environments/Environment Staging Kominfo.yml` | Staging |
| `environments/Env Production.yml` | Production |
| `environments/Simkopdes Dev.yml` | API eksternal SIMKOPDES (bukan KDMP) |

Sesuaikan `base_url` staging/prod ke `/api/v1` jika server sudah dimigrasi (legacy `/api` deprecated).

## Urutan uji (disarankan)

1. Pilih **Environment Local**
2. **Authentication → Login** — token & data user disimpan otomatis ke env (`token`, `user_id`, …)
3. Modul lain memakai Bearer `{{token}}` (collection auth)

## Struktur folder

Request digroup per modul (Authentication, Simpanan, Marketplace, Pinjaman, Anggota, Kurir, Program Tabungan, SIMKOPDES, dll.) selaras dengan [docs/api/](../docs/api/).

## Catatan

- Variable `token` bersifat secret — jangan commit nilai token ke Git.
- Folder **SIMKOPDES** mencampur request inbound KDMP (`{{base_url}}/technology-provider-member/...`) dan request langsung ke API Merah Putih (URL hardcoded).
- Collection asli pernah di `OneDrive/Documents/bruno/KDMP`; salinan resmi untuk repo ada di folder ini.
