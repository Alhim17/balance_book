# BalanceBook Backend (`BalanceBookBe`)

Backend REST API dan Panel Admin Web untuk aplikasi **BalanceBook**, dibangun dengan **Laravel 13 (PHP ^8.3)** dan **Filament v5**.

> Lihat [README utama](../README.md) untuk panduan lengkap full-stack, [docs/API.md](../docs/API.md) untuk kontrak seluruh endpoint REST API, dan [docs/ARCHITECTURE.md](../docs/ARCHITECTURE.md) untuk skema database & arsitektur.

## Quick Start

```bash
cp .env.example .env
composer setup
php artisan serve --host=0.0.0.0 --port=8000
```

Atau jalankan semua layanan dev (server, queue listener, pail log, Vite) sekaligus:

```bash
composer dev
```

## Perintah Penting

| Perintah | Fungsi |
|---|---|
| `composer setup` | Install dependensi, generate `APP_KEY`, migrasi DB, dan build aset Vite |
| `composer dev` | Menjalankan server Laravel, queue, pail, dan Vite secara bersamaan |
| `composer test` | Membersihkan cache config (`config:clear`) lalu menjalankan seluruh test suite PHPUnit (`sqlite :memory:`) |
| `php artisan test --filter=AuthTest` | Menjalankan test spesifik |
| `./vendor/bin/pint` | Memformat kode PHP sesuai preset Laravel |
| `npm run build` | Build aset frontend Vite + Tailwind CSS v4 untuk Filament Admin |

## Variabel Lingkungan Penting (`.env`)

- `DB_CONNECTION` — `mysql` (atau `sqlite` untuk dev cepat; automated tests otomatis memakai `sqlite :memory:` via `phpunit.xml`).
- `GOOGLE_WEB_CLIENT_ID` — Web OAuth Client ID (`client_type: 3`) untuk validasi `aud` pada `POST /api/google-login`.
- `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` — konfigurasi pengiriman email OTP pendaftaran.
- `OTP_EXPIRY_MINUTES` (default `5`), `OTP_MAX_ATTEMPTS` (default `5`), `OTP_RESEND_SECONDS` (default `60`), `OTP_MAX_RESENDS` (default `5`), `OTP_LOG_CODE` (`false` di produksi).
