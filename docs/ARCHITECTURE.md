# Arsitektur & Desain Teknis BalanceBook

Dokumen ini menjelaskan arsitektur sistem, alur autentikasi & pendaftaran OTP, skema database, keamanan, serta internal aplikasi Android dan panel admin Filament.

---

## 1. Gambaran Arsitektur Sistem

```mermaid
flowchart LR
    subgraph Android["Android App (BalanceBookFe)"]
        UI["Activities & Fragments\n(Material 3 + ViewBinding)"]
        Auth["Login / Register\n(PasswordValidator + Firebase Auth)"]
        Lock["AppLock + BiometricAuth\n(Local BiometricPrompt)"]
        Net["ApiClient (Retrofit + OkHttp)\n+ SessionManager"]
        UI --> Net
        Auth --> Net
        UI --> Lock
    end

    subgraph Backend["Laravel 13 Backend (BalanceBookBe)"]
        API["REST API (/api/*)\n+ Throttle + auth.api"]
        OTP["RegistrationOtpService"]
        Admin["Filament v5 Admin (/admin)\n+ Kelola Keuangan"]
        API --> OTP
    end

    DB[("Database\nMySQL / SQLite")]
    SMTP["SMTP Mailer\n(Email OTP)"]
    Google["Google OAuth\ntokeninfo"]

    Net -- "HTTPS / HTTP (adb reverse)\nBearer Token" --> API
    API --> DB
    Admin --> DB
    OTP --> SMTP
    API --> Google
```

---

## 2. Alur Pendaftaran Akun Baru (Anti-Bot + OTP 2 Langkah)

```mermaid
sequenceDiagram
    actor User
    participant App as RegisterActivity (Android)
    participant API as AuthController (/api/register*)
    participant OTP as RegistrationOtpService
    participant DB as Database
    participant Mail as SMTP Mailer

    User->>App: Isi Nama, Email, Password, Konfirmasi
    App->>App: PasswordValidator (min 8, A-Z, 0-9) + live checklist
    App->>API: POST /api/register (throttle:6,1)
    API->>API: Validasi nama, email unik, password (>=8, A-Z, 0-9, confirmed)
    API->>OTP: request(name, email, password)
    OTP->>DB: Simpan ke registration_otps (password & kode OTP di-hash)
    OTP->>Mail: Kirim kode OTP 6 digit (berlaku 5 menit)
    API-->>App: 200 OK { email, expires_in, resend_in }

    User->>App: Masukkan 6 digit kode OTP
    App->>API: POST /api/register/verify (throttle:12,1)
    API->>OTP: verify(email, code)
    OTP->>DB: Cek hash kode, expiry, & attempts (maks 5)
    OTP->>DB: Buat record di tabel users (email_verified_at terisi) & hapus pending OTP
    API->>DB: Terbitkan api_token (sha256)
    API-->>App: 201 Created { token, user }
    App->>App: Simpan sesi ke SessionManager & buka MainActivity
```

---

## 3. Skema Database

Seluruh migrasi berada di `BalanceBookBe/database/migrations/`.

### Tabel `users`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `BIGINT UNSIGNED` (PK) | ID pengguna |
| `name` | `VARCHAR(255)` | Nama lengkap |
| `email` | `VARCHAR(255)` (UNIQUE) | Alamat email |
| `email_verified_at` | `TIMESTAMP` (nullable) | Terisi saat OTP pendaftaran diverifikasi |
| `password` | `VARCHAR(255)` | Hash bcrypt kata sandi |
| `remember_token` | `VARCHAR(100)` (nullable) | Token sesi web Filament |
| `api_token` | `VARCHAR(64)` (UNIQUE, nullable) | `sha256` dari Bearer token mobile aktif |
| `currency` | `VARCHAR(10)` | Default `'IDR'` |
| `dark_mode` | `BOOLEAN` | Default `false` |
| `is_admin` | `BOOLEAN` | Default `false` (hak akses panel Filament `/admin`) |
| `created_at` / `updated_at` | `TIMESTAMP` | Timestamps |

### Tabel `wallets`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `BIGINT UNSIGNED` (PK) | ID dompet |
| `name` | `VARCHAR(80)` (UNIQUE) | Nama dompet (mis. Bank Utama, Tunai) |
| `type` | `VARCHAR(30)` | Default `'bank'` |
| `color` | `VARCHAR(20)` (nullable) | Warna label hex di admin |
| `is_active` | `BOOLEAN` | Default `true` |
| `created_at` / `updated_at` | `TIMESTAMP` | Timestamps |

### Tabel `transactions`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `BIGINT UNSIGNED` (PK) | ID transaksi |
| `user_id` | `FK -> users.id` (`CASCADE`) | Pemilik transaksi |
| `wallet_id` | `FK -> wallets.id` (`SET NULL`, nullable) | Dompet terkait (dipakai panel admin) |
| `type` | `ENUM('income','expense')` | Tipe transaksi |
| `category` | `VARCHAR(120)` | Nama kategori |
| `note` | `TEXT` (nullable) | Catatan transaksi |
| `amount` | `DECIMAL(14,2)` | Nominal transaksi (`>= 0.01`) |
| `transaction_date` | `DATE` | Tanggal transaksi (`<= today`) |
| `created_at` / `updated_at` | `TIMESTAMP` | Timestamps |

**Index `transactions`:** `(user_id, transaction_date)`, `(user_id, type)`, `(user_id, wallet_id)`.

### Tabel `registration_otps`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `BIGINT UNSIGNED` (PK) | ID pending registrasi |
| `name` | `VARCHAR(255)` | Nama calon pengguna |
| `email` | `VARCHAR(255)` (UNIQUE) | Email ternormalisasi (lowercase + trim) |
| `password` | `VARCHAR(255)` | Password sudah di-hash sebelum masuk DB |
| `code_hash` | `VARCHAR(255)` | Hash kode OTP 6 digit |
| `attempts` | `TINYINT UNSIGNED` | Jumlah percobaan salah (maks. `OTP_MAX_ATTEMPTS`, default 5) |
| `resend_count` | `INT UNSIGNED` | Jumlah pengiriman kode (maks. `OTP_MAX_RESENDS`, default 5) |
| `last_sent_at` | `TIMESTAMP` | Waktu kirim terakhir (untuk cooldown `OTP_RESEND_SECONDS`) |
| `expires_at` | `TIMESTAMP` | Batas masa berlaku kode (`OTP_EXPIRY_MINUTES`, default 5 menit) |

---

## 4. Desain Internal Aplikasi Android (`BalanceBookFe`)

### Struktur Layar & Navigasi
- **Auth Flow**:
  - `LoginActivity`: login email/password + Google Sign-In (`GoogleSignInClient` → Firebase `signInWithCredential` → `POST /api/google-login`).
  - `RegisterActivity`: 2 langkah (*Data Akun* + `PasswordValidator` checklist → *Verifikasi OTP 6 digit*).
- **Main Flow (`MainActivity`)**:
  - `NavHostFragment` (`nav_graph.xml`) dengan 4 tab utama di `BottomNavigationView`:
    1. `DashboardFragment` (Beranda)
    2. `HistoryFragment` (Riwayat)
    3. `ReportsFragment` (Laporan + `SimpleLineChartView`)
    4. `SettingsFragment` (Profil & Pengaturan)
  - `FloatingActionButton` (`fabAdd`) membuka `AddTransactionActivity` (mode tambah maupun edit transaksi).
  - `lockOverlay` pada `MainActivity` mengunci tampilan saat `AppLock.shouldLock()` aktif hingga user lolos `BiometricPrompt`.

### Manajemen Tema (`ThemeManager` + `AppScope`)
- Dua palet warna simetris: `res/values/colors.xml` (Terang, default) dan `res/values-night/colors.xml` (Gelap).
- Nilai lokal di SharedPreferences (`balancebook_theme`) adalah **sumber kebenaran utama** agar toggle langsung berubah dan tidak berbalik saat jaringan lambat.
- Nilai server (`user.dark_mode`) hanya dipakai bila user belum pernah memilih tema sendiri di perangkat (`ThemeManager.syncFromServer`).
- Permintaan `PATCH /api/settings` dari toggle tema dijalankan di `AppScope.scope` (bukan `viewLifecycleOwner.lifecycleScope`) agar tetap selesai walaupun ganti tema me-recreate Activity.
- Setiap Activity memanggil `ThemeManager.applyStoredTheme(this)` sebelum `setContentView` dan `applySystemBarInsets(binding.root)` untuk menyesuaikan warna ikon status/navigation bar.

### Stabilitas Jaringan (`BalanceBookApp` & `ApiClient`)
- **Resolusi Base URL (`ApiClient`)**:
  1. Override runtime dari `ApiEndpointStore` (SharedPreferences) bila diatur.
  2. Default `BuildConfig.API_BASE_URL` (`debug`: `http://localhost:8000/api/`, `release`: URL produksi di `app/build.gradle.kts`).
- **Crash Guard (`BalanceBookApp`)**: menangani `IOException` / `CancellationException` tak tertangkap dari OkHttp/Retrofit saat kabel USB dicabut atau koneksi terputus, sementara tetap meneruskan bug fatal (seperti `NullPointerException`) agar mudah didiagnosis.
- **Cleartext Allowlist (`network_security_config.xml`)**: HTTP polos hanya diizinkan untuk `localhost`, `127.0.0.1`, `10.0.2.2`, dan IP LAN dev tertentu; domain lainnya wajib HTTPS.

---

## 5. Panel Admin Web (Filament v5)

Panel admin berada di `/admin` (`App\Providers\Filament\AdminPanelProvider`):
- **Widget Dashboard**:
  - `AdminOverview`: ringkasan KPI pengguna, pendapatan, pengeluaran, dan arus kas bersih bulanan.
  - `CashflowChart`: grafik perbandingan pendapatan & pengeluaran per periode.
  - `ExpenseBreakdownChart`: alokasi pengeluaran per kategori.
  - `ProfitLossReport`: laporan laba rugi ringkas.
  - `RecentTransactions`: tabel transaksi terbaru dengan fitur pencarian dan hapus cepat.
- **Halaman Khusus**: `KelolaKeuangan` (`/admin/kelola-keuangan`) untuk input cepat, edit, filter, dan hapus transaksi beserta dompet (`Wallet`).
- **Resources**: `UserResource` & `TransactionResource`.

---

## 6. Checklist Persiapan Rilis Produksi

- [ ] Atur `APP_ENV=production`, `APP_DEBUG=false`, `OTP_LOG_CODE=false` di `.env` server produksi.
- [ ] Konfigurasikan SMTP produksi yang stabil untuk pengiriman email OTP.
- [ ] Pastikan `GOOGLE_WEB_CLIENT_ID` di `.env` produksi cocok dengan Web Client ID di Firebase/Google Cloud.
- [ ] Ganti `API_BASE_URL` di `BalanceBookFe/app/build.gradle.kts` dari placeholder ke domain HTTPS produksi (akhiri dengan `/`).
- [ ] Daftarkan SHA-1 & SHA-256 keystore release (atau Play App Signing key) ke Firebase Console dan perbarui `google-services.json`.
- [ ] Jalankan `composer test` (backend) dan `./gradlew test assembleRelease` (Android) sebelum distribusi.
