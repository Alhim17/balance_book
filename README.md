# BalanceBook

**BalanceBook** adalah aplikasi manajemen keuangan pribadi full-stack yang terdiri dari aplikasi Android native (**Kotlin + Material 3**) dan backend API + panel admin web (**Laravel 13 + Filament v5**).

Dirancang untuk pencatatan pemasukan dan pengeluaran harian dalam Rupiah (`IDR`) dengan tampilan modern (mode terang & gelap), grafik analitik interaktif, keamanan akun berlapis (syarat kata sandi kuat + OTP email + rate limiting + kunci biometrik), serta ekspor data CSV.

---

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Arsitektur & Tech Stack](#arsitektur--tech-stack)
- [Struktur Proyek](#struktur-proyek)
- [Prasyarat](#prasyarat)
- [Instalasi & Menjalankan Backend (`BalanceBookBe`)](#instalasi--menjalankan-backend-balancebookbe)
- [Instalasi & Menjalankan Android (`BalanceBookFe`)](#instalasi--menjalankan-android-balancebookfe)
- [Keamanan & Anti-Bot](#keamanan--anti-bot)
- [Pengujian & Kualitas Kode](#pengujian--kualitas-kode)
- [Cuplikan Tampilan](#cuplikan-tampilan)
- [Dokumentasi Lanjutan](#dokumentasi-lanjutan)
- [Troubleshooting](#troubleshooting)

---

## Fitur Utama

### Aplikasi Android (`BalanceBookFe`)
- **Autentikasi & Keamanan Akun Baru**:
  - Registrasi 2 langkah dengan verifikasi **kode OTP 6 digit via Email** (akun baru dibuat hanya setelah kode terverifikasi).
  - **Syarat kata sandi anti-bot** saat membuat akun baru: minimal **8 karakter**, minimal **1 huruf kapital (`A-Z`)**, dan minimal **1 angka (`0-9`)**, dilengkapi *live checklist* & bar kekuatan kata sandi real-time.
  - **Login Google (Firebase Auth + Google Sign-In)** dengan verifikasi token di server.
  - **Kunci Aplikasi Biometrik** (verifikasi wajah / sidik jari / PIN perangkat via `BiometricPrompt`, data 100% lokal di perangkat dengan masa tenggang 20 detik).
- **Beranda (Dashboard)**:
  - Kartu saldo utama dengan status surplus/defisit riil bulan berjalan.
  - Kartu KPI **Pemasukan**, **Pengeluaran**, dan **Tabungan** bulan ini.
  - Grafik donat **Rincian Pengeluaran** (top 4 kategori) dan daftar **Transaksi Terbaru** yang dapat langsung diketuk untuk diedit.
  - Dialog **Ringkasan Keuangan** cepat dari header.
- **Riwayat Transaksi**:
  - Pencarian *real-time* (server-side dengan debounce 300ms) serta filter berdasarkan **rentang tanggal (`dari`–`sampai`)**, **kategori**, dan **tipe** (`Pemasukan`/`Pengeluaran`).
  - Tambah, edit, dan hapus transaksi dengan validasi nominal Rupiah (`id-ID`).
- **Laporan Keuangan**:
  - Pilihan periode **Bulanan** (6 bulan terakhir), **Triwulan** (4 kuartal terakhir), dan **Tahunan** (12 bulan tahun berjalan).
  - Grafik kurva Bezier tren pengeluaran, perbandingan batang *Pemasukan vs Pengeluaran vs Tabungan*, *Arus Kas Bersih*, badge tren perubahan pengeluaran, dan rincian *Kategori Teratas*.
- **Pengaturan & Preferensi**:
  - **Mode Gelap / Terang** dengan prioritas lokal (*local-first*) yang disinkronkan ke server di latar belakang via `AppScope`.
  - **Ekspor CSV** berformat UTF-8 BOM langsung ke folder `Downloads` perangkat agar terbaca rapi di Microsoft Excel.

### Backend API & Panel Admin (`BalanceBookBe`)
- **REST API** lengkap di `/api/*` dengan autentikasi Bearer Token kustom (`sha256` di tabel `users.api_token`, rotasi token tiap login).
- **Panel Admin Filament v5** di `/admin`:
  - Dashboard analitik (*AdminOverview*, *CashflowChart*, *ExpenseBreakdownChart*, *ProfitLossReport*, *RecentTransactions*).
  - Halaman **Kelola Keuangan** (`/admin/kelola-keuangan`) untuk pencatatan, penyaringan, dan pengelolaan transaksi serta dompet (`wallets`).
  - CRUD Manajemen Pengguna (`UserResource`) dan Transaksi (`TransactionResource`).

---

## Arsitektur & Tech Stack

| Komponen | Teknologi |
|---|---|
| **Android App** | Kotlin 2.0.21, AGP 8.11.1, minSdk 26 (Android 8.0), compileSdk/targetSdk 36 |
| **Android UI & Navigasi** | Material 3 (`1.13.0`), ViewBinding, ConstraintLayout, Navigation Component (`2.8.6`) |
| **Android Networking & Auth** | Retrofit 2.11, OkHttp 4.12, Gson, Firebase Auth BOM 34.2, Google Sign-In, Biometric `1.2.0-alpha05` |
| **Backend API** | Laravel 13, PHP `^8.3`, Custom `auth.api` Bearer Token Middleware |
| **Admin Web Panel** | Filament `^5.4`, Livewire, Tailwind CSS v4, Vite |
| **Database** | MySQL (produksi/dev lokal) & SQLite `:memory:` (otomatis untuk automated tests) |
| **Testing & Lint** | PHPUnit 12 (`composer test`), Laravel Pint, JUnit 4 (`./gradlew test`) |

---

## Struktur Proyek

```text
BalanceBook/
├── README.md                       # Dokumentasi utama proyek
├── AGENTS.md                       # Konvensi & catatan teknis proyek
├── docs/
│   ├── API.md                      # Referensi lengkap endpoint REST API
│   ├── ARCHITECTURE.md             # Arsitektur, skema database, keamanan & alur sistem
│   ├── preview/                    # Cuplikan tampilan web admin & Android
│   └── shots/                      # Dokumentasi visual fitur (tema, biometrik, Google Sign-In)
├── BalanceBookBe/                  # Backend Laravel 13 + Filament v5
│   ├── app/
│   │   ├── Filament/               # Pages, Resources, Widgets admin panel
│   │   ├── Http/
│   │   │   ├── Controllers/Api/    # Auth, Dashboard, Report, Transaction, Settings, Export
│   │   │   └── Middleware/         # AuthenticateApiToken (auth.api)
│   │   ├── Mail/                   # RegistrationOtpMail
│   │   ├── Models/                 # User, Transaction, Wallet, RegistrationOtp
│   │   └── Services/               # RegistrationOtpService
│   ├── config/otp.php              # Konfigurasi masa berlaku & batas OTP
│   ├── database/migrations/        # Skema tabel database
│   ├── routes/api.php              # Daftar seluruh endpoint API mobile
│   └── tests/Feature/              # 80 automated tests (Auth, OTP, Dashboard, Report, dll.)
└── BalanceBookFe/                  # Aplikasi Android Native (Kotlin)
    ├── app/
    │   ├── build.gradle.kts        # Konfigurasi build & API_BASE_URL
    │   ├── google-services.json.example  # Template konfigurasi Firebase
    │   └── src/
    │       ├── main/java/com/kelas/balancebook/
    │       │   ├── LoginActivity.kt, RegisterActivity.kt, MainActivity.kt, AddTransactionActivity.kt
    │       │   ├── data/           # ApiClient, BalanceBookApi, ApiModels, SessionManager
    │       │   ├── ui/             # dashboard, history, reports (+SimpleLineChartView), settings
    │       │   └── util/           # PasswordValidator, ThemeManager, AppLock, BiometricAuth, dll.
    │       └── test/               # Unit tests (termasuk PasswordValidatorTest)
    ├── DEV_NETWORKING.md           # Panduan koneksi HP fisik via USB (`adb reverse`)
    ├── GOOGLE_SIGNIN_FIX.md        # Panduan setup SHA-1/SHA-256 & Firebase OAuth
    ├── start-dev.cmd / start-dev.ps1 / dev-reverse.sh
```

---

## Prasyarat

- **Backend**:
  - PHP `>= 8.3` dengan ekstensi umum Laravel (`pdo_mysql` / `pdo_sqlite`, `mbstring`, `openssl`, `curl`)
  - Composer `>= 2.x`
  - Node.js `>= 20` & npm (hanya untuk build aset Vite/Filament web admin)
  - MySQL / MariaDB (opsional; bisa memakai SQLite untuk pengembangan cepat)
- **Android**:
  - Android Studio (Ladybug / terbaru) atau Android SDK Command-line Tools (SDK 36)
  - JDK 17+ (compile target Java 11)
  - ADB (`adb`) untuk pengujian via USB di perangkat fisik

---

## Instalasi & Menjalankan Backend (`BalanceBookBe`)

1. **Masuk ke folder backend dan salin konfigurasi environment:**
   ```bash
   cd BalanceBookBe
   cp .env.example .env
   ```

2. **Install dependensi dan inisialisasi proyek:**
   ```bash
   composer install
   php artisan key:generate
   ```

3. **Sesuaikan berkas `.env`:**
   - **Database**: gunakan `DB_CONNECTION=sqlite` (pastikan file `database/database.sqlite` ada) atau atur `DB_CONNECTION=mysql` dengan `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
   - **OTP Email**: untuk dev lokal gunakan `MAIL_MAILER=log` dan `OTP_LOG_CODE=true` agar kode OTP tercatat di `storage/logs/laravel.log`, atau isi kredensial SMTP (mis. Gmail App Password) untuk pengiriman email nyata.
   - **Google Sign-In**: isi `GOOGLE_WEB_CLIENT_ID` dengan Web Client ID (`client_type: 3`) dari proyek Firebase / Google Cloud Anda.

4. **Jalankan migrasi database:**
   ```bash
   php artisan migrate
   ```

5. **Build aset frontend (hanya jika membuka Filament Admin di browser):**
   ```bash
   npm install
   npm run build
   ```

6. **Jalankan server pengembangan:**
   ```bash
   php artisan serve --host=0.0.0.0 --port=8000
   ```
   - API mobile aktif di `http://localhost:8000/api/`
   - Panel Admin Filament aktif di `http://localhost:8000/admin`

---

## Instalasi & Menjalankan Android (`BalanceBookFe`)

1. **Siapkan konfigurasi Firebase (`google-services.json`):**
   - Unduh `google-services.json` dari Firebase Console untuk package `com.kelas.balancebook` (atau gunakan template [google-services.json.example](BalanceBookFe/app/google-services.json.example) sebagai referensi struktur) lalu simpan di `BalanceBookFe/app/google-services.json`.
   - Daftarkan sidik jari **SHA-1** dan **SHA-256** debug Anda (`./gradlew signingReport`) ke Firebase Console agar Google Sign-In berfungsi (lihat [GOOGLE_SIGNIN_FIX.md](BalanceBookFe/GOOGLE_SIGNIN_FIX.md)).

2. **Atur SDK lokal (`local.properties`):**
   Android Studio akan membuatnya otomatis, atau buat manual di `BalanceBookFe/local.properties`:
   ```properties
   sdk.dir=C\:\\Users\\<USER>\\AppData\\Local\\Android\\Sdk
   ```

3. **Hubungkan perangkat ke backend Laravel:**
   - **HP Fisik via USB (Direkomendasikan — Windows):**
     ```powershell
     .\BalanceBookFe\start-dev.cmd
     ```
     Atau manual di Linux/macOS/Git Bash:
     ```bash
     cd BalanceBookFe
     ./dev-reverse.sh   # menjalankan: adb reverse tcp:8000 tcp:8000
     ```
     Build `debug` diarahkan otomatis ke `http://localhost:8000/api/`.
   - **Android Emulator:** gunakan runtime override ke `http://10.0.2.2:8000/api/` atau arahkan `API_BASE_URL` di `app/build.gradle.kts`.
   - **WiFi / LAN:** tambahkan IP LAN mesin dev ke `BalanceBookFe/app/src/main/res/xml/network_security_config.xml`.

4. **Build & Install APK Debug:**
   ```bash
   cd BalanceBookFe
   ./gradlew assembleDebug
   ./gradlew installDebug
   ```
   > **Catatan Release:** Sebelum build produksi (`./gradlew assembleRelease`), ganti placeholder `API_BASE_URL` di `BalanceBookFe/app/build.gradle.kts` dengan URL HTTPS server produksi Anda dan daftarkan SHA-1 keystore release.

---

## Keamanan & Anti-Bot

BalanceBook menerapkan perlindungan berlapis untuk mencegah bot dan melindungi data finansial:

1. **Validasi Kata Sandi Ketat pada Akun Baru** (client + server):
   - Minimal **8 karakter**
   - Minimal **1 huruf kapital (`A-Z`)**
   - Minimal **1 angka (`0-9`)**
   - Konfirmasi kata sandi harus identik
2. **Verifikasi OTP Email 2 Langkah**:
   - Data pendaftaran ditahan di tabel `registration_otps` (password dan kode OTP disimpan dalam bentuk hash `bcrypt`, bukan plaintext).
   - Akun `users` tidak pernah dibuat sebelum kode 6 digit diverifikasi (maksimal 5 percobaan salah, masa berlaku default 5 menit, jeda kirim ulang 60 detik, maksimal 5 kali kirim ulang).
3. **Rate Limiting Endpoint Autentikasi**:
   - `POST /api/register`: `6 request / menit`
   - `POST /api/register/verify`: `12 request / menit`
   - `POST /api/login`: `15 request / menit`
   - `POST /api/google-login`: `15 request / menit`
4. **Token API SHA-256 & Rotasi**:
   - Token acak 64 karakter hanya dikirim sekali saat login/verifikasi; database menyimpan `hash('sha256', $token)`.
   - Logout menghapus token di database sehingga sesi langsung tidak berlaku.
5. **Kunci Biometrik Lokal (`BiometricPrompt`)**:
   - Pemindaian wajah/sidik jari ditangani langsung oleh sistem keamanan perangkat Android (TEE); tidak ada izin kamera atau pengiriman data biometrik ke server.

---

## Pengujian & Kualitas Kode

### Backend (`BalanceBookBe`)
Selalu jalankan via `composer test` (membersihkan cache konfigurasi lalu menjalankan PHPUnit dengan SQLite `:memory:`):

```bash
cd BalanceBookBe
composer test
```

Format kode sesuai standar Laravel Pint:
```bash
./vendor/bin/pint --test
```

### Android (`BalanceBookFe`)
```bash
cd BalanceBookFe
./gradlew test
./gradlew assembleDebug
```

---

## Cuplikan Tampilan

| Panel Admin (Dark) | Panel Admin (Light) |
|---|---|
| ![Dashboard Admin Dark](docs/preview/dashboard-dark.png) | ![Dashboard Admin Light](docs/preview/dashboard-light.png) |

| Android Beranda (Dark) | Android Laporan (Dark) | Android Pengaturan (Light) |
|---|---|---|
| ![Android Dashboard](docs/preview/android/dashboard-dark.png) | ![Android Reports](docs/preview/android/reports-dark.png) | ![Android Settings](docs/preview/android/settings-now.png) |

---

## Dokumentasi Lanjutan

- [**Referensi REST API Lengkap (`docs/API.md`)**](docs/API.md) — daftar seluruh endpoint, parameter, aturan validasi, dan contoh JSON request/response.
- [**Arsitektur, Skema Database & Keamanan (`docs/ARCHITECTURE.md`)**](docs/ARCHITECTURE.md) — diagram arsitektur, alur OTP, struktur tabel database, manajemen tema, dan checklist rilis.
- [**Koneksi Dev USB & Networking (`BalanceBookFe/DEV_NETWORKING.md`)**](BalanceBookFe/DEV_NETWORKING.md) — panduan `adb reverse`, emulator, dan WiFi LAN.
- [**Panduan Google Sign-In (`BalanceBookFe/GOOGLE_SIGNIN_FIX.md`)**](BalanceBookFe/GOOGLE_SIGNIN_FIX.md) — penyelesaian error `code=10 DEVELOPER_ERROR` dan konfigurasi SHA-1/SHA-256.

---

## Troubleshooting

- **`Tidak bisa terhubung ke server`**: pastikan `php artisan serve --host=0.0.0.0 --port=8000` berjalan dan jalankan ulang `adb reverse tcp:8000 tcp:8000` setiap kali kabel USB dicabut-pasang.
- **`401 Unauthorized`**: token sesi sudah kedaluwarsa/dirotasi karena login ulang di tempat lain atau base URL salah. Silakan masuk kembali di aplikasi.
- **Google Sign-In `code=10` / `12500`**: SHA-1 keystore debug/release belum terdaftar di Firebase / Google Cloud OAuth Client (gunakan dialog **"Aktifkan Login Google"** di aplikasi untuk menyalin SHA-1 APK yang terpasang).
- **Email OTP tidak masuk saat dev lokal**: set `MAIL_MAILER=log` dan `OTP_LOG_CODE=true` di `BalanceBookBe/.env`, lalu baca kode OTP di `BalanceBookBe/storage/logs/laravel.log`.
