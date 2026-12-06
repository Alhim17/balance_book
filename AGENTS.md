# AGENTS.md — BalanceBook

Two independent projects, no shared root tooling or workspace. No git repo / CI at this path.

- `BalanceBookBe/` — Laravel 13 API (PHP ^8.3). Serves Filament admin (web) + JSON API under `/api` for the Android app.
- `BalanceBookFe/` — Native Android app (Kotlin, AGP 8.11.1 / Kotlin 2.0.21, `com.kelas.balancebook`, minSdk 26). Only API consumer.

## Backend (`BalanceBookBe/`)

- Entrypoints: `routes/api.php` (all mobile endpoints), `bootstrap/app.php` (middleware wiring), `app/Http/Controllers/Api/`, `app/Models/` (`User`, `Transaction` only).
- Auth is **custom, not Sanctum** despite `laravel/sanctum` in `composer.json`: `auth.api` alias → `App\Http\Middleware\AuthenticateApiToken`, which checks `Authorization: Bearer <token>` against `users.api_token` stored as `sha256`. `issueToken()` in `AuthController` rotates a single token per login; `logout` nulls it (invalidates all sessions). Don't "migrate" this to Sanctum unasked.
- Google login: verifies `id_token` via `oauth2.googleapis.com/tokeninfo`, enforces `services.google.client_id` (`GOOGLE_WEB_CLIENT_ID` env) and `email_verified === 'true'`. Needs network + env var to work.
- DB mismatch: committed `.env` points to **MySQL** (`balance_book` @ 127.0.0.1), `.env.example` and tests use **sqlite**. `phpunit.xml` forces sqlite `:memory:`, so tests don't need MySQL. Run migrations after switching drivers: `php artisan migrate`.
- Commands (run in `BalanceBookBe/`):
  - `composer setup` — install + key + migrate + frontend build (first run)
  - `composer dev` — serve + queue:listen + pail + vite concurrently
  - `composer test` — `config:clear` + `artisan test` (always use this, not bare phpunit)
  - Single test: `php artisan test --filter=TestName` or `php artisan test tests/Feature/XTest.php`
  - Format: `./vendor/bin/pint` (Laravel preset, no config file)
  - Frontend assets: `npm run dev` / `npm run build` (Vite + Tailwind v4). Only needed for Filament/web views, not the mobile API.

## Frontend (`BalanceBookFe/`)

- Entrypoints: `app/src/main/java/com/kelas/balancebook/` — `data/remote/BalanceBookApi.kt` (endpoint list mirrors `routes/api.php`), `data/remote/ApiClient.kt` (base-URL + `Bearer` header logic), `data/local/SessionManager.kt` (token), `data/local/ApiEndpointStore.kt` (runtime URL override).
- Base URL resolution (first wins): `ApiEndpointStore` SharedPreferences override (`ApiClient.setBaseUrlOverride`) → `BuildConfig.API_BASE_URL` (`debug` = `http://localhost:8000/api/`, `release` = placeholder `https://balancebook.example.com/api/` in `app/build.gradle.kts` — must be replaced for real releases). Retrofit override must end with `/`.
- Dev against physical phone over USB: `php artisan serve --host=0.0.0.0 --port=8000` in Be, then `./dev-reverse.sh` (= `adb reverse tcp:8000 tcp:8000`) in Fe; re-run after unplug. See `DEV_NETWORKING.md`. Emulator uses `10.0.2.2`; LAN IPs need adding to `app/src/main/res/xml/network_security_config.xml` (cleartext allowlist, currently `localhost`, `10.0.2.2`, `192.168.1.5`, `192.168.1.9`).
- Commands (run in `BalanceBookFe/`): `./gradlew installDebug`, `./gradlew test`, `./gradlew assembleRelease`. Needs `local.properties` SDK path + `google-services.json` (present) for Firebase Auth/Google Sign-In.

## Cross-cutting gotchas

- API contract: backend returns `user.currency` + `dark_mode`; keep `ApiModels.kt` in sync when changing `userPayload()` or transaction fields.
- `401 Unauthorized` from the app usually means missing/rotated token (re-login), or wrong base URL — check `ApiClient.baseUrl` / `adb reverse --list` before touching auth code.

## Tema (mode gelap/terang)

- Dua palet: `app/src/main/res/values/colors.xml` (TERANG, default) dan
  `app/src/main/res/values-night/colors.xml` (GELAP). Nama color harus sama di
  keduanya; jangan menaruh warna gelap di `values/colors.xml`.
- Toggle ada di `ui/settings/SettingsFragment.kt` lewat `util/ThemeManager.kt`.
  Sumber kebenaran tampilan = nilai LOKAL (SharedPreferences); nilai server
  (`user.dark_mode`) hanya dipakai bila user belum pernah memilih
  (`ThemeManager.syncFromServer`). Tema tidak boleh "balik sendiri" saat server
  lambat/gagal.
- Sinkronisasi PATCH `/settings` dari toggle HARUS berjalan di `util/AppScope.kt`
  (bukan `viewLifecycleOwner.lifecycleScope`), karena mengganti tema me-recreate
  Activity sehingga scope layar langsung dibatalkan.
- Setiap Activity baru wajib memanggil `ThemeManager.applyStoredTheme(this)`
  sebelum `setContentView`, dan `applySystemBarInsets` sudah menyesuaikan warna
  ikon status bar dengan mode aktif.

## Kunci aplikasi (verifikasi wajah / sidik jari)

- Memakai **BiometricPrompt** sistem (`androidx.biometric:biometric:1.2.0-alpha05`),
  bukan kamera sendiri: tidak ada izin kamera, tidak ada foto/template wajah yang
  disimpan atau dikirim ke server.
- `util/AppLock.kt` = preferensi lokal (`shared_prefs/balancebook_security.xml`:
  `app_lock_enabled`, `app_lock_last_unlock_at`) + masa tenggang `GRACE_MS` 20 detik.
- `util/BiometricAuth.kt` = cek ketersediaan & pembungkus prompt. Autentikator:
  `BIOMETRIC_WEAK or DEVICE_CREDENTIAL` (wajah "weak" tetap bisa; ada fallback PIN/pola).
- Gerbang: `MainActivity` menampilkan `lockOverlay` (activity_main.xml) di `onStart`
  bila `AppLock.shouldLock()`. Overlay menutupi seluruh layar + `clickable=true`
  sehingga konten di belakangnya tidak bisa disentuh.
- Toggle: Profil → "Kunci Verifikasi Wajah" (`rowBiometric`/`switchBiometric` di
  `fragment_settings.xml`). Saat mengaktifkan, user wajib lolos verifikasi sekali.
- Bila sensor/enrollment hilang, `showLockScreen()` mematikan fitur otomatis agar
  user tidak terkunci permanen; tersedia juga jalan keluar "Keluar dari akun".
- JANGAN naikkan versi androidx.biometric ke 1.4.x selama proyek masih memakai
  Kotlin 2.0.21 — metadata Kotlin 2.2 tidak kompatibel.

## Google Sign-In

- Alur: `LoginActivity` (GoogleSignInClient → idToken) → Firebase
  `signInWithCredential` → `POST /api/google-login` (backend verifikasi ke
  `oauth2.googleapis.com/tokeninfo`, cek `aud` = `GOOGLE_WEB_CLIENT_ID`, dan
  `email_verified === 'true'`).
- `GOOGLE_WEB_CLIENT_ID` WAJIB diisi di `BalanceBookBe/.env` (web client dari
  `google-services.json`, `client_type: 3`). Kosong = backend menerima token dari
  client mana pun.
- Error `code=10 DEVELOPER_ERROR` = SHA-1 keystore belum terdaftar di project
  OAuth, bukan bug kode. Nilai SHA-1 debug + langkah perbaikannya ada di
  `BalanceBookFe/GOOGLE_SIGNIN_FIX.md` (`./gradlew signingReport` untuk nilai baru).
- Jangan lagi memeriksa `result.resultCode` sebelum `ApiException` pada
  ActivityResult Google — kegagalan Google juga mengembalikan RESULT_CANCELED
  sehingga penyebab asli jadi tersembunyi.
