# Planning Komprehensif Perbaikan BalanceBook

> **STATUS EKSEKUSI (diperbarui):** Fase 1–3 **SELESAI** di implementasi kode. Verifikasi runtime
> dilakukan di **Windows** (target DB **MySQL**, bukan SQLite).

## STATUS: Perubahan yang Sudah Diterapkan

**Target DB = MySQL** (keputusan user). Karena itu **premis "ganti `DATE_FORMAT` karena SQLite"
DIBATALKAN** — `DATE_FORMAT` **dipertahankan** (MySQL-native). `phpunit.xml` tetap memaksa
sqlite `:memory:`; di Windows jalankan tes dengan MySQL (lihat panduan di bawah) atau pasang
`pdo_sqlite`.

### Backend (selesai)

| ID | Item | Status | File |
|---|---|---|---|
| BE-1 | `show/update/delete` transaksi scoped per-user; `/recent` sebelum `/{id}` + `whereNumber` | ✅ | `TransactionController.php`, `routes/api.php` |
| BE-2 | Validasi `store/update`: category trim+blank ditolak, `amount decimal:0,2|min:0.01`, `date_format:Y-m-d|before_or_equal:today`, `note ""→null` | ✅ | `TransactionController.php` |
| BE-3 | `index`: `to after_or_equal:from`, escape `%_\` pada `search`, pagination `page/per_page` + `meta` | ✅ | `TransactionController.php` |
| BE-4 | Login gagal → **401**; register: email lowercase+trim, `$user->refresh()` | ✅ | `AuthController.php` |
| BE-5 | Settings kunci IDR: `name sometimes|nullable|string` (null/"" diabaikan, tidak 500), `currency in:IDR` | ✅ | `SettingsController.php` |
| BE-6 | Dashboard: `whereBetween`→`whereDate`+`toDateString`; tambah `?month=YYYY-MM`; tambah `summary.month` | ✅ | `DashboardController.php` |
| BE-7 | Report: timeline **ikut periode** (monthly 6 / quarterly 4 / yearly 12), alias `period_expenses`, `subQuartersNoOverflow`, baseline-nol→`null`+`expense_change_is_new`; ekspresi month_key **dipilih per-driver** (MySQL `DATE_FORMAT` / pgsql `to_char` / sqlite `strftime`) via `monthKeyExpression()` | ✅ | `ReportController.php` |
| BE-8 | Export: filter paritas `index`, `cursor()`+`StreamedResponse`, kolom `ID`+BOM, filename bertanggal, guard null | ✅ | `ExportController.php` |
| BE-9 | `dark_mode` ditambah ke `Fillable` | ✅ | `User.php` |
| — | Tes PHPUnit: Auth, Transaction (CRUD+validasi), Report, Settings, Dashboard, Export + `TransactionFactory` + helper `actingAsApiUser` | ✅ | `tests/Feature/*`, `tests/TestCase.php`, `database/factories/TransactionFactory.php` |

### Frontend (selesai)

| ID | Item | Status | File |
|---|---|---|---|
| FE-1 | Kunci IDR: popup USD/EUR dihapus, baris currency statis, `CurrencyUtils.format` selalu Rp | ✅ | `SettingsFragment.kt`, `CurrencyUtils.kt`, `fragment_settings.xml` |
| FE-2 | History server-driven: `search` (debounce 300ms), filter `to`, reset per-chip, info pagination, kategori dari server | ✅ | `HistoryFragment.kt`, `fragment_history.xml` |
| FE-3 | Reports: double request dihapus, grafik dari `report.timeline`, `±`/warna/`is_new`, dialog kategori, padding `-` dihapus | ✅ | `ReportsFragment.kt` |
| FE-4 | Dashboard: pakai `percent` server, `normalizePercentages`+padding dihapus, 2 request paralel | ✅ | `DashboardFragment.kt` |
| FE-5 | Auth UX: password tidak di-trim, validasi email+min-8 klien, `ApiErrorParser`, progress via disable tombol | ✅ | `LoginActivity.kt`, `RegisterActivity.kt`, `ApiErrorParser.kt` |
| FE-6 | Settings sinkron: rollback tema saat gagal, `me` saja (tak ada 2 GET), guard double-tap export, notice logout offline | ✅ | `SettingsFragment.kt` |
| FE-7 | Retrofit/OkHttp singleton per base URL, log `HEADERS` (token tak tercetak), `usesCleartextTraffic="false"`, validasi URL | ✅ | `ApiClient.kt`, `AndroidManifest.xml` |
| FE-8 | CRUD UI: API `GET/PUT/DELETE transactions/{id}`, klik adapter → edit, mode edit + dialog hapus, refresh via `ActivityResult` | ✅ | `BalanceBookApi.kt`, `ApiModels.kt`, `TransactionAdapter.kt`, `AddTransactionActivity.kt` |

> Catatan: `ApiErrorParser` baru menggantikan tampilan error mentah (`HTTP 422 ...`) di
> Login/Register/History/Reports/AddTransaction.

---

## PANDUAN VERIFIKASI (Windows)

**Backend** (di `BalanceBookBe/`):
1. `composer install`
2. Siapkan MySQL, samakan `.env` (`DB_CONNECTION=mysql`, `DB_DATABASE=balance_book`).
3. `php artisan migrate` (opsional `--seed`).
4. Tes: `composer test` — **atau** bila ingin pakai MySQL untuk tes, buat DB tes dan set
   `DB_CONNECTION=mysql` + `DB_DATABASE=balance_book_test` di `phpunit.xml`.
   (Alternatif: pasang `pdo_sqlite`/`sqlite3` agar `:memory:` jalan tanpa MySQL.)
5. Format: `./vendor/bin/pint`.
6. Jalankan API: `php artisan serve --host=0.0.0.0 --port=8000`.

**Frontend** (di `BalanceBookFe/`):
1. Pastikan `local.properties` menunjuk SDK.
2. Build: `./gradlew assembleDebug` lalu `./gradlew installDebug`.
3. Tes: `./gradlew test`.
4. Uji manual: `adb reverse tcp:8000 tcp:8000` (re-run setelah unplug), lalu edit/hapus transaksi,
   cek export CSV di Excel, cek 401 → login.

---


> Ruang lingkup: seluruh fungsi utama **kecuali Google login / Google service** (diabaikan sesuai permintaan).
> Keputusan user yang dipakai: **(1) CRUD transaksi lengkap boleh ditambah, (2) timeline laporan mengikuti periode, (3) kunci IDR saja.**
> Disusun dari crosscheck langsung terhadap kode — semua referensi `file:baris` terverifikasi.

## 1. Peta Sistem (kondisi saat ini)

### 1.1 Backend — `BalanceBookBe/` (Laravel 13, PHP ^8.3)

| Method | Route | Controller@method | Auth |
|---|---|---|---|
| POST | `/api/register` | `AuthController@register` | publik |
| POST | `/api/login` | `AuthController@login` | publik |
| GET | `/api/me` | `AuthController@me` | `auth.api` |
| POST | `/api/logout` | `AuthController@logout` | `auth.api` |
| GET | `/api/dashboard/summary` | `DashboardController@summary` | `auth.api` |
| GET | `/api/reports/overview?period=` | `ReportController@overview` | `auth.api` |
| GET | `/api/settings` | `SettingsController@show` | `auth.api` |
| PATCH | `/api/settings` | `SettingsController@update` | `auth.api` |
| GET | `/api/transactions` | `TransactionController@index` | `auth.api` |
| POST | `/api/transactions` | `TransactionController@store` | `auth.api` |
| GET | `/api/transactions/recent` | `TransactionController@recent` | `auth.api` |
| GET | `/api/export/csv` | `ExportController@csv` | `auth.api` |

- Auth custom (`auth.api` → `AuthenticateApiToken`, cek `Bearer` vs `users.api_token` sha256), **bukan Sanctum**.
- Model hanya `User` dan `Transaction`. DB dev: MySQL (`balance_book`); test: SQLite `:memory:` (`phpunit.xml:26-27`).
- CRUD transaksi **tidak lengkap**: hanya `index/store/recent`. Tidak ada `show/update/delete`.

### 1.2 Frontend — `BalanceBookFe/` (Kotlin, `com.kelas.balancebook`)

- `BalanceBookApi.kt` ↔ `routes/api.php`: relasi **1:1, tidak ada endpoint yatim / 404**.
- `ApiModels.kt`: semua key request/response **sinkron** dengan backend (`dark_mode`, `transaction_date`, `password_confirmation`, `current_balance`, `month_*`, `chart_total`, `top_categories`, `month_key`, `monthly_expenses`, `expense_change_percent`, `net_cash_flow`).
- Masalah utama ada di **perilaku**, bukan kontrak nama field (detail di §2–§3).

---

## 2. Hasil Crosscheck Backend (terverifikasi per file)

### 2.1 `TransactionController.php` — KRITIS: CRUD tak lengkap + validasi longgar

- Hanya 3 method (`index:11`, `recent:59`, `store:79`). **Hilang**: `GET /transactions/{id}`, `PUT/PATCH /transactions/{id}`, `DELETE /transactions/{id}`. Salah input nominal/kategori tidak bisa dikoreksi dari aplikasi.
- `index:13-20`: tanpa pagination (hanya `limit ≤ 200`, default 100), tanpa validasi `from ≤ to` (rentang terbalik lolos → hasil kosong tanpa pesan).
- `index:30-31`: `search` LIKE tanpa escape `%_` (input `%` mengembalikan semua; binding aman dari SQLi, tapi semantik filter bocor).
- `store:81-87`: `category="   "` (spasi) lolos `required|string`; `amount=0.001` lolos `numeric|gt:0` lalu ter-rounding diam-diam jadi `0.00` di `decimal(14,2)`; `transaction_date` masa depan diterima; `note ""` vs `null` tidak dinormalisasi.
- `store:86`: `transaction_date` validasi `date` longgar — kontrak format `Y-m-d` tidak eksplisit (risiko geser zona waktu bila FE kirim ISO datetime).
- Tipe `amount` dari cast `decimal:2` terserial sebagai **string**, sedangkan dashboard/report me-cast `(float)` — inkonsistensi tipe antar endpoint.

### 2.2 `AuthController.php`

- `login:47-51`: kredensial salah return **`422`**, harusnya **`401`** (middleware memakai `401`). FE harus menangani dua kode untuk kasus yang sama.
- `register:23-27`: `$user` hasil `create()` tidak di-`refresh()` sebelum `userPayload()` (risiko minor field default belum terisi tergantung driver).
- `register:17-21`: email tanpa normalisasi lowercase/trim; `name` tanpa `trim`/batas bawah (`" "` berpotensi lolos).
- `logout:131-140`: mengasumsikan `$request->user()` non-null (aman selama tetap dalam grup `auth.api`, tapi rapuh bila route dipindah).
- `User.php:15`: `Fillable` **kurang `dark_mode`** (saat ini aman karena assignment langsung di `SettingsController:42`, tapi mass-assignment `dark_mode` di masa depan akan silent-drop).
- `User.php:40-43`: `canAccessPanel() = true` untuk **semua user mobile** — dicatat saja, di luar scope tanpa persetujuan.

### 2.3 `DashboardController.php:12-61`

- `chart_total == month_expense` (baris 56-57) — field duplikat, FE bingung pakai yang mana.
- `whereBetween(transaction_date, [Carbon datetime, Carbon datetime])` (baris 15-16, 24, 29, 34) vs kolom bertipe `date` — benar di MySQL tapi rapuh di SQLite (perbandingan string datetime vs date di tepi bulan). Aman: `whereDate` / `toDateString()`.
- Tanpa parameter bulan — selalu bulan berjalan server. FE tidak bisa melihat dashboard bulan lalu.
- Edge null/empty sudah benar (`sum` kosong → `0`, `top_categories` kosong → `[]`).

### 2.4 `ReportController.php:12-114` — KRITIS: 3 cacat

1. **`DATE_FORMAT()` MySQL-only (baris 64)** — gagal di SQLite/Postgres (`no such function: DATE_FORMAT`). Membuat `composer test` (sqlite) tidak bisa menguji report. Wajib diganti agregasi lintas-driver.
2. **Timeline mengabaikan `period` (baris 61-63)** — selalu 6 bulan terakhir + hanya `expense`, walau `period=yearly/quarterly`.
3. **Field duplikat + nama salah semantik (baris 78, 81-83)**: `monthly_expenses == expenses`, `savings == net_cash_flow`; nama `monthly_expenses` salah untuk periode yearly.
4. `expense_change_percent = 0` bila baseline `0` (baris 38-40) — menyembunyikan pertumbuhan dari nol (0 → 1jt terbaca 0%).
5. `quarterly` memakai `subQuarter()` tanpa `NoOverflow` (baris 104-105), tidak konsisten dengan monthly yang memakai `subMonthNoOverflow` (baris 110-111).

### 2.5 `SettingsController.php:23-57` — KRITIS: validasi

- `currency`: hanya `max:10` — terima `"XXX"`, `"123"`, `"$$$"`, `""`. `strtoupper(null)` menyimpan `""` (baris 37-39).
- `name`: `{"name":""}` menyimpan nama kosong; `{"name":null}` → `name=null` → pelanggaran NOT NULL → **500**.
- Dengan keputusan **kunci IDR**: `currency` harus `in:IDR` (atau field dihapus dari API sekalian).

### 2.6 `ExportController.php:10-44` — KRITIS: tanpa paritas filter

- Tanpa filter apapun — user memfilter di UI lalu export mendapat **isi berbeda** (seluruh histori).
- `->get()` sekaligus tanpa `cursor()/chunk()` + tanpa `StreamedResponse` — risiko OOM pada histori besar.
- Tanpa kolom `ID` (re-impor/rekonsiliasi tak mungkin); tanpa BOM UTF-8 (kategori/note non-ASCII rusak di Excel Windows); filename statis tanpa tanggal.
- `transaction_date->toDateString()` (baris 23) asumsi non-null tanpa guard.

### 2.7 Migrasi & Tes

- `000100_add_mobile_fields:12-14`: `api_token(64) unique` OK; `currency default IDR`, `dark_mode default false` OK.
- `000200_create_transactions:13-23`: FK `user_id cascadeOnDelete` benar; `enum income/expense` benar; index `[user_id,transaction_date]` + `[user_id,type]` bagus; **`amount` tanpa check `>0` di DB** (hanya validasi aplikasi).
- `tests/`: hanya `GET / → 200` + `assertTrue(true)`; **nol coverage** untuk auth/transaksi/dashboard/report/settings/export; `RefreshDatabase` dikomentari.

---

## 3. Hasil Crosscheck Frontend (terverifikasi per file)

### 3.1 `HistoryFragment.kt` — filter tidak sinkron dengan server

- Search **hanya lokal di memori** (`applyLocalSearchAndRender:180`) — `search` BE (didukung server) **tidak pernah dikirim** (`loadTransactions:117-124` hanya kirim `type/category/from/limit`). Data di atas 200 tidak pernah ditemukan.
- Hanya filter `from`, **tanpa `to`** — rentang tanggal tak mungkin; reset hanya global (`chipMore:99`), tak bisa clear per-chip.
- `limit=200` hard-code = max BE — tanpa pagination; >200 transaksi terpotong diam-diam.
- Daftar kategori (`showCategoryMenu:199`) dibangun dari data yang sudah terpotong — kategori di luar 200 tak ter-discover.
- `ivMoreOptions:107` Toast mati (`"Options"`).

### 3.2 `ReportsFragment.kt`

- **Double request saat start**: `onViewCreated→loadReport() (baris 49)` + `setupPeriodToggle→selectPeriod(0)→loadReport() (baris 84)`.
- `bindMonthlyChart:152` selalu bangun 6 kunci bulan terakhir — **menyesatkan untuk quarterly/yearly**.
- `tvExpenseChange:127` tampil `${percent}%` tanpa tanda `+/−`/warna; kasus baseline-nol tak dijelaskan.
- `bindTopCategories:203` mengikat 3 teratas dinamis ke view bernama `Housing/Food/Transport` + `Toast` untuk "view all" (terpotong untuk banyak kategori — seharusnya dialog/bottom-sheet).
- Padding `TopCategoryDto("-",0,0)` (baris 215) menampilkan legend palsu `- / 0%`.

### 3.3 `DashboardFragment.kt`

- `renderExpenseBreakdown:99` **mengabaikan `percent` server**, hitung ulang via `normalizePercentages:144` (bisa beda dengan BE 1-desimal); padding `("-",0,0)` (baris 106) legend palsu.
- `loadDashboard:79-80` dua request sekuensial (bisa paralel); currency dari cache `SessionManager` bisa basi; tanpa loading/shimmer/empty-state untuk recent.

### 3.4 `SettingsFragment.kt`

- **2 GET redundan** (`me` + `settings`, baris 98-99) — `me.user` sudah memuat `currency/dark_mode`.
- Optimistic UI tanpa rollback: Toast `Currency: X` (baris 70) + `ThemeManager.setAndApply` (baris 79) diterapkan **sebelum** PATCH sukses.
- `UpdateSettingsRequest.name` tidak pernah diisi dari UI (field mati).
- Currency UI (IDR/USD/EUR, baris 63-66) **dihapus** mengikuti keputusan kunci-IDR.
- `logout:197-222` fire-and-forget — selalu `clear+redirect` walau offline (token server tetap hidup; implikasi keamanan dicatat).
- Export: cek `isSuccessful/body` sudah benar; tanpa guard double-tap.

### 3.5 Auth & util

- `LoginActivity`: `password.trim()` merusak kata sandi ber-spasi; tanpa validasi format email; error tampil `HTTP 422...` mentah (body JSON `message` tidak diurai); tanpa progress; `tvForgot` TODO mati.
- `RegisterActivity`: tanpa cek format email / `min:8` sisi klien (baru gagal setelah round-trip 422); masalah `trim()` + pesan mentah sama.
- `TransactionAdapter.kt:32-34`: hard-code `Rp` — **kini benar** setelah keputusan kunci-IDR.
- `CurrencyUtils.kt:23` + `TransactionUiMapper`: `toLong()` memotong sen; `dto.id.toInt()` overflow teoritis (rapikan saat sentuh file ini).
- `Transaction.kt`: `amount:Long` — pertahankan (IDR tak bersen) atau dokumentasikan pembulatan di BE `decimal:0,2`.
- `AuthErrorHandler.kt`: hanya tangani 401 `HttpException`; tidak dipakai di Login/Register.
- `ApiClient.kt:62`: bangun Retrofit/OkHttp **baru setiap `service()`**; `LOG BODY` di debug mencetak token; `normalizeBaseUrl` tak divalidasi untuk URL rusak.
- `AndroidManifest.xml:17` `usesCleartextTraffic="true"` **bertentangan** dengan `network_security_config.xml:25` (`base-config false`) — samakan ke `false`.

---

## 4. Rencana Perbaikan

### Fase 1 — Backend: kebenaran data (kerjakan dulu, FE bergantung padanya)

| ID | Item | File | Kriteria terima |
|---|---|---|---|
| BE-1 | Tambah `show/update/delete` transaksi scoped per-user (`findOrFail` → 404 antar-user); letakkan `/recent` **sebelum** `/{id}` | `TransactionController.php`, `routes/api.php:25-27` | Edit/hapus milik sendiri OK; id milik user lain → 404; `/recent` tetap OK |
| BE-2 | `store/update`: `category` trim + tolak blank; `amount` tambah `decimal:0,2\|min:0.01`; `transaction_date` `date_format:Y-m-d\|before_or_equal:today`; `note ""→null` | `TransactionController.php:81-87` | `category="   "`, `amount=0.001`, tanggal masa depan → 422 |
| BE-3 | `index`: `to` tambah `after_or_equal:from`; escape `%_\` pada `search`; tambah pagination `page/per_page` + `meta{total,page}` (backward-compat) | `TransactionController.php:13-20,30-31,51-52` | `from>to` → 422; `%` tak bocor; page bekerja |
| BE-4 | Login gagal → `401`; register: normalisasi email `lower+trim`, `$user->refresh()` sebelum respons | `AuthController.php:15-60` | Satu kode untuk kredensial salah |
| BE-5 | Settings kunci IDR: `name` `sometimes\|string\|min:1` + abaikan bila `null`; `currency` `in:IDR` | `SettingsController.php:23-57` | `name:""`→422; `name:null`→bukan 500; `currency:"USD"`→422 |
| BE-6 | Dashboard: `whereBetween`→`whereDate`/`toDateString()`; tambah `?month=YYYY-MM` opsional (default bulan berjalan) | `DashboardController.php:12-61` | Hasil identik MySQL vs SQLite di tepi bulan |
| BE-7 | Report lintas-driver: ganti `DATE_FORMAT` (baris 64) dengan grouping di PHP; timeline ikut periode (monthly→6 `YYYY-MM`, quarterly→4 kuartal, yearly→12 bulan); tambah alias `period_expenses` (pertahankan `monthly_expenses` untuk kompatibilitas); `subQuarterNoOverflow`; baseline-nol → `null` + `is_new:true` | `ReportController.php:12-114` | 3 periode benar di SQLite; `composer test` bisa uji report |
| BE-8 | Export: filter paritas `index`; `cursor()`+`StreamedResponse`; kolom `ID` + BOM; filename bertanggal; guard `?->toDateString() ?? ''` | `ExportController.php:10-44` | Export terfilter = tabel terfilter; 10rb+ baris tak OOM; Excel Windows benar |
| BE-9 | Tambah `dark_mode` ke `Fillable` | `User.php:15` | Mass-assignment aman |

Urutan saran: **BE-2 → BE-5 → BE-7 → BE-8 → BE-1 → BE-4/BE-6** (validasi + settings + report/export dulu karena FE bergantung; CRUD setelah kontrak stabil).

### Fase 2 — Frontend: kunci IDR + samakan perilaku

| ID | Item | File | Kriteria terima |
|---|---|---|---|
| FE-1 | Kunci IDR: hapus popup USD/EUR (label IDR statis); sederhanakan `format()` ke `id-ID/Rp` (signature tetap) | `SettingsFragment.kt:62-74,187-195`, `CurrencyUtils.kt:7-28` | Tak ada lagi pilihan currency asing |
| FE-2 | History server-driven: kirim `search` (debounce ±300ms) + `to`; tambah date-picker `to` + reset per-chip; ikuti pagination BE (atau pesan "200 pertama" bila pagination ditunda); hapus/isi `ivMoreOptions` | `HistoryFragment.kt` | Cari data >200 ketemu; rentang tanggal bekerja |
| FE-3 | Laporan: hapus double request; render grafik generik dari `report.timeline`; `expense_change` tampil `+/−`/warna + status `is_new`; dialog ganti Toast kategori; bind kategori dinamis | `ReportsFragment.kt` | Satu request per ganti periode; grafik benar untuk 3 periode |
| FE-4 | Dashboard: pakai `percent` server; hapus `normalizePercentages` + padding `"-"` (sembunyikan legend kosong); tambah loading/empty; paralelkan 2 request | `DashboardFragment.kt` | Legend tak ada `- / 0%` palsu |
| FE-5 | Auth UX: hapus `trim()` password; validasi email + min-8 register di klien; helper `parseApiMessage()` untuk 422/401; tambah progress | `LoginActivity`, `RegisterActivity` | Pesan error Indonesia yang benar, bukan `HTTP 422...` |
| FE-6 | Settings sinkron: rollback optimistic bila PATCH gagal; gabung `me+settings`; kunci double-tap export; tandai logout-lokal-bila-offline | `SettingsFragment.kt` | Tema/currency tak divergen saat gagal |
| FE-7 | Singleton Retrofit/OkHttp; log debug `HEADERS`; `usesCleartextTraffic="false"` | `ApiClient.kt`, `AndroidManifest.xml:17` | Tak ada rebuild client per call; token tak tercetak |

### Fase 3 — CRUD UI (baru)

| ID | Item | File | Kriteria terima |
|---|---|---|---|
| FE-8 | `GET/PUT/DELETE transactions/{id}`; click listener di adapter; `AddTransactionActivity` mode edit (prefill + PUT) + dialog hapus (DELETE) + konfirmasi; refresh via `ActivityResult` | `BalanceBookApi.kt`, `TransactionAdapter.kt`, `AddTransactionActivity.kt` | Edit/hapus round-trip dengan BE-1 |

### Fase 4 — Verifikasi

- **BE**: `composer test` (wajib, bukan bare phpunit) + test baru: register/login/me/logout, `store` valid/gagal (blank category, `0.001`, masa depan), `from>to`, report 3 periode di SQLite, export terfilter, update/delete 404 antar-user. Format: `./vendor/bin/pint`.
- **FE**: `./gradlew test` + uji manual USB (`php artisan serve --host=0.0.0.0` + `./dev-reverse.sh`; re-run setelah unplug), 401→login, export→Excel, edit/hapus round-trip.
- **Kontrak**: perbarui tabel endpoint↔FE call↔DTO setiap kali field ditambah/dihapus (`period_expenses`, `is_new`, kolom `ID` CSV, pagination `meta`).

---

## 5. Keputusan yang Sudah Dikunci vs Masih Terbuka

**Dikunci oleh user:**
1. CRUD lengkap (edit/hapus + detail) → **dilaksanakan** (BE-1 + FE-8).
2. Timeline mengikuti periode → **dilaksanakan** (BE-7 + FE-3).
3. Kunci IDR → **dilaksanakan** (BE-5 + FE-1).

**Rekomendasi default (ubah bila user keberatan):**
4. `chart_total`/`monthly_expenses` dipertahankan sebagai alias (aman, non-breaking); FE pakai `month_expense`/`expenses`.
5. Baseline-nol → `null` + `is_new:true` (bukan `100.0`).
6. Pagination `page/per_page` (bukan cursor).
7. `canAccessPanel()=true` dan single-token tanpa expiry **tidak diubah** (di luar scope; hardening P2 ditunda).

---

## 6. Estimasi Urutan Eksekusi

```
BE-2 ─▶ BE-5 ─▶ BE-7 ─▶ BE-8 ─▶ BE-1 ─▶ BE-4/BE-6/BE-9
                                            │
                    ┌───────────────────────┘
                    ▼
FE-1 ─▶ FE-2 ─▶ FE-3 ─▶ FE-4 ─▶ FE-5 ─▶ FE-6 ─▶ FE-7 ─▶ FE-8 ─▶ Fase 4
```

Alasan: validasi + settings + report/export adalah prasyarat perilaku FE; CRUD dikerjakan setelah kontrak stabil agar FE-8 langsung menarget API final.
