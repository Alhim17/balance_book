# Dokumentasi REST API BalanceBook

Dokumentasi lengkap seluruh endpoint JSON API yang dilayani oleh `BalanceBookBe` (`routes/api.php`) untuk aplikasi Android `BalanceBookFe`.

---

## Informasi Umum

- **Base URL (Debug / USB `adb reverse`)**: `http://localhost:8000/api/`
- **Base URL (Android Emulator)**: `http://10.0.2.2:8000/api/`
- **Header Wajib**:
  ```http
  Accept: application/json
  Content-Type: application/json
  ```
- **Header Endpoint Terproteksi (`auth.api`)**:
  ```http
  Authorization: Bearer <plain_token_64_karakter>
  ```
- **Format Tanggal**: ISO `YYYY-MM-DD` (mis. `2026-12-06`).
- **Mata Uang**: Aplikasi dikunci ke Rupiah Indonesia (`IDR`).

---

## Rate Limiting (Anti-Bot & Brute Force)

| Endpoint | Batas |
|---|---|
| `POST /api/register` | 6 request / menit + jeda kirim ulang OTP 60 detik (`OTP_RESEND_SECONDS`) |
| `POST /api/register/verify` | 12 request / menit + maksimal 5 kali kode salah per sesi OTP |
| `POST /api/login` | 15 request / menit |
| `POST /api/google-login` | 15 request / menit |

---

## Format Error Standar

### 401 Unauthorized
```json
{
  "message": "Unauthorized"
}
```

### 422 Unprocessable Entity (Validasi)
```json
{
  "message": "Kata sandi harus mengandung minimal 1 huruf kapital (A-Z).",
  "errors": {
    "password": [
      "Kata sandi harus mengandung minimal 1 huruf kapital (A-Z)."
    ]
  }
}
```

### 429 Too Many Requests
```json
{
  "message": "Kode baru bisa dikirim ulang dalam 45 detik.",
  "errors": {
    "email": [
      "Kode baru bisa dikirim ulang dalam 45 detik."
    ]
  }
}
```

---

## 1. Autentikasi

### 1.1 Registrasi Langkah 1 — Minta Kode OTP
`POST /api/register` *(Publik, `throttle:6,1`)*

Memvalidasi data pendaftaran dan mengirim kode OTP 6 digit ke email. Akun **belum dibuat** pada tahap ini.

**Aturan Validasi:**
- `name`: wajib, string, maks. 255 karakter.
- `email`: wajib, format email valid, maks. 255 karakter, belum terdaftar di `users.email`.
- `password`: wajib, string, **minimal 8 karakter**, **minimal 1 huruf kapital (`A-Z`)**, **minimal 1 angka (`0-9`)**, dan cocok dengan `password_confirmation`.

**Request Body:**
```json
{
  "name": "Budi Santoso",
  "email": "budi@example.com",
  "password": "Password123",
  "password_confirmation": "Password123"
}
```

**Response `200 OK`:**
```json
{
  "message": "Kode OTP sudah dikirim ke email Anda",
  "email": "budi@example.com",
  "expires_in": 300,
  "resend_in": 60
}
```

**Kemungkinan Error:**
- `422`: validasi gagal (email sudah dipakai, password kurang dari 8 karakter, tidak mengandung huruf kapital, tidak mengandung angka, atau konfirmasi tidak cocok).
- `429`: terlalu cepat meminta kirim ulang atau melampaui batas kirim ulang (`OTP_MAX_RESENDS`).
- `503`: gagal mengirim email via SMTP.

---

### 1.2 Registrasi Langkah 2 — Verifikasi OTP & Buat Akun
`POST /api/register/verify` *(Publik, `throttle:12,1`)*

Memverifikasi kode 6 digit. Bila cocok, akun dibuat di tabel `users` (`email_verified_at` terisi), data pending dihapus, dan token API diterbitkan.

**Request Body:**
```json
{
  "email": "budi@example.com",
  "code": "482910"
}
```

**Response `201 Created`:**
```json
{
  "message": "Pendaftaran berhasil",
  "token": "64-char-plain-bearer-token...",
  "user": {
    "id": 1,
    "name": "Budi Santoso",
    "email": "budi@example.com",
    "currency": "IDR",
    "dark_mode": false
  }
}
```

---

### 1.3 Login Email & Kata Sandi
`POST /api/login` *(Publik, `throttle:15,1`)*

Memverifikasi email dan kata sandi lalu menerbitkan token API baru (menggantikan token lama).

**Request Body:**
```json
{
  "email": "budi@example.com",
  "password": "Password123"
}
```

**Response `200 OK`:**
```json
{
  "message": "Login berhasil",
  "token": "64-char-plain-bearer-token...",
  "user": {
    "id": 1,
    "name": "Budi Santoso",
    "email": "budi@example.com",
    "currency": "IDR",
    "dark_mode": false
  }
}
```

**Response `401 Unauthorized`:**
```json
{
  "message": "Email atau kata sandi salah"
}
```

---

### 1.4 Login Google
`POST /api/google-login` *(Publik, `throttle:15,1`)*

Memverifikasi `id_token` ke `https://oauth2.googleapis.com/tokeninfo`, memeriksa kecocokan `aud` dengan `GOOGLE_WEB_CLIENT_ID` (jika diisi) serta `email_verified === "true"`. Bila email belum ada, akun baru otomatis dibuat.

**Request Body:**
```json
{
  "id_token": "<google-id-token>"
}
```

**Response `200 OK`:**
```json
{
  "message": "Login Google berhasil",
  "token": "64-char-plain-bearer-token...",
  "user": {
    "id": 2,
    "name": "Siti Rahma",
    "email": "siti@gmail.com",
    "currency": "IDR",
    "dark_mode": false
  }
}
```

---

### 1.5 Profil Pengguna Aktif
`GET /api/me` *(Terproteksi `auth.api`)*

**Response `200 OK`:**
```json
{
  "user": {
    "id": 1,
    "name": "Budi Santoso",
    "email": "budi@example.com",
    "currency": "IDR",
    "dark_mode": false
  }
}
```

---

### 1.6 Logout
`POST /api/logout` *(Terproteksi `auth.api`)*

Menghapus `api_token` user di database sehingga token tidak lagi berlaku.

**Response `200 OK`:**
```json
{
  "message": "Logout berhasil"
}
```

---

## 2. Dashboard & Laporan

### 2.1 Ringkasan Dashboard
`GET /api/dashboard/summary` *(Terproteksi `auth.api`)*

**Query Parameter:**
- `month` *(opsional)*: format `YYYY-MM` (default: bulan berjalan server).

**Response `200 OK`:**
```json
{
  "summary": {
    "month": "2026-12",
    "current_balance": 7500000,
    "month_income": 10000000,
    "month_expense": 2500000,
    "month_savings": 7500000,
    "chart_total": 2500000,
    "top_categories": [
      { "category": "Makanan & Minuman", "amount": 1200000, "percent": 48 },
      { "category": "Transportasi", "amount": 800000, "percent": 32 },
      { "category": "Belanja", "amount": 500000, "percent": 20 }
    ]
  }
}
```
> `current_balance` adalah total pemasukan sepanjang waktu dikurangi total pengeluaran sepanjang waktu.

---

### 2.2 Ringkasan Laporan Keuangan
`GET /api/reports/overview` *(Terproteksi `auth.api`)*

**Query Parameter:**
- `period` *(opsional)*: `monthly` (default, 6 bucket bulan), `quarterly` (4 bucket kuartal), atau `yearly` (12 bucket bulan dalam tahun berjalan).

**Response `200 OK`:**
```json
{
  "report": {
    "period": "monthly",
    "start_date": "2026-12-01",
    "end_date": "2026-12-31",
    "period_expenses": 2500000,
    "monthly_expenses": 2500000,
    "expense_change_percent": -12.5,
    "expense_change_is_new": false,
    "income": 10000000,
    "expenses": 2500000,
    "savings": 7500000,
    "net_cash_flow": 7500000,
    "top_categories": [
      { "category": "Makanan & Minuman", "amount": 1200000, "percent": 48 }
    ],
    "timeline": [
      { "month_key": "2026-07", "label": "Jul", "amount": 1800000 },
      { "month_key": "2026-08", "label": "Agu", "amount": 2100000 },
      { "month_key": "2026-09", "label": "Sep", "amount": 1950000 },
      { "month_key": "2026-10", "label": "Okt", "amount": 2400000 },
      { "month_key": "2026-11", "label": "Nov", "amount": 2857142 },
      { "month_key": "2026-12", "label": "Des", "amount": 2500000 }
    ]
  }
}
```
> Jika pengeluaran periode sebelumnya `0`, `expense_change_percent` bernilai `null` dan `expense_change_is_new` bernilai `true`.

---

## 3. Transaksi

Semua endpoint transaksi hanya mengakses milik user yang sedang login. Akses ke ID milik user lain mengembalikan `404 Not Found`.

### 3.1 Daftar & Filter Transaksi
`GET /api/transactions` *(Terproteksi `auth.api`)*

**Query Parameter (semua opsional):**
- `search`: teks pencarian pada `category` dan `note` (wildcard `%` dan `_` di-escape aman).
- `type`: `income` atau `expense`.
- `category`: nama kategori persis.
- `from`: tanggal awal (`YYYY-MM-DD`).
- `to`: tanggal akhir (`YYYY-MM-DD`, wajib `>= from`).
- `page`: halaman (min `1`, default `1`).
- `per_page` / `limit`: jumlah item per halaman (`1..200`, default `100`).

**Response `200 OK`:**
```json
{
  "transactions": [
    {
      "id": 15,
      "user_id": 1,
      "wallet_id": null,
      "type": "expense",
      "category": "Makanan & Minuman",
      "note": "Makan siang",
      "amount": "45000.00",
      "transaction_date": "2026-12-06",
      "created_at": "2026-12-06T05:10:00.000000Z",
      "updated_at": "2026-12-06T05:10:00.000000Z"
    }
  ],
  "meta": {
    "total": 1,
    "page": 1,
    "per_page": 100,
    "last_page": 1
  }
}
```

---

### 3.2 Transaksi Terbaru
`GET /api/transactions/recent` *(Terproteksi `auth.api`)*

**Query Parameter:**
- `limit` *(opsional)*: `1..20` (default `5`).

**Response `200 OK`:**
```json
{
  "transactions": [ ... ]
}
```

---

### 3.2b Daftar Kategori Transaksi
`GET /api/transactions/categories` *(Terproteksi `auth.api`)*

Mengembalikan daftar kategori unik (terurut alfabetis) dari seluruh transaksi milik pengguna aktif untuk mengisi filter kategori secara ringan.

**Response `200 OK`:**
```json
{
  "categories": ["Belanja", "Gaji", "Makanan & Minuman", "Transportasi"]
}
```

---

### 3.3 Detail Transaksi
`GET /api/transactions/{id}` *(Terproteksi `auth.api`, `{id}` numerik)*

**Response `200 OK`:**
```json
{
  "transaction": { ... }
}
```

---

### 3.4 Tambah Transaksi
`POST /api/transactions` *(Terproteksi `auth.api`)*

**Aturan Validasi:**
- `type`: wajib, `income` atau `expense`.
- `category`: wajib, string, maks. 120 karakter, tidak boleh hanya spasi.
- `note`: opsional/nullable, string, maks. 1000 karakter (spasi kosong dinormalisasi ke `null`).
- `amount`: wajib, numerik, maks. 2 angka desimal, minimal `0.01`.
- `transaction_date`: wajib, format tegas `Y-m-d`, tidak boleh tanggal masa depan (`<= today`).

**Request Body:**
```json
{
  "type": "expense",
  "category": "Makanan & Minuman",
  "note": "Kopi pagi",
  "amount": 28000,
  "transaction_date": "2026-12-06"
}
```

**Response `201 Created`:**
```json
{
  "message": "Transaksi berhasil disimpan",
  "transaction": { ... }
}
```

---

### 3.5 Perbarui Transaksi
`PUT /api/transactions/{id}` atau `PATCH /api/transactions/{id}` *(Terproteksi `auth.api`)*

Menggunakan kontrak validasi yang sama persis dengan `POST /api/transactions`.

**Response `200 OK`:**
```json
{
  "message": "Transaksi berhasil diperbarui",
  "transaction": { ... }
}
```

---

### 3.6 Hapus Transaksi
`DELETE /api/transactions/{id}` *(Terproteksi `auth.api`)*

**Response `200 OK`:**
```json
{
  "message": "Transaksi berhasil dihapus"
}
```

---

## 4. Pengaturan & Ekspor

### 4.1 Lihat Pengaturan
`GET /api/settings` *(Terproteksi `auth.api`)*

**Response `200 OK`:**
```json
{
  "settings": {
    "currency": "IDR",
    "dark_mode": false
  }
}
```

---

### 4.2 Perbarui Pengaturan
`PATCH /api/settings` *(Terproteksi `auth.api`)*

**Request Body (semua field opsional):**
```json
{
  "name": "Budi Santoso",
  "currency": "IDR",
  "dark_mode": true
}
```
> `currency` hanya menerima `"IDR"`. Nilai lain mengembalikan `422`. Field `name` kosong/`null` diabaikan aman (tidak mengubah nama lama).

**Response `200 OK`:**
```json
{
  "message": "Pengaturan diperbarui",
  "user": {
    "id": 1,
    "name": "Budi Santoso",
    "email": "budi@example.com",
    "currency": "IDR",
    "dark_mode": true
  }
}
```

---

### 4.3 Ekspor Transaksi ke CSV
`GET /api/export/csv` *(Terproteksi `auth.api`)*

Mendukung parameter filter opsional yang sama dengan `GET /api/transactions` (`search`, `type`, `category`, `from`, `to`).

**Response `200 OK`:**
- Header `Content-Type: text/csv; charset=UTF-8`
- Header `Content-Disposition: attachment; filename="balancebook-transactions-YYYY-MM-DD.csv"`
- Diawali UTF-8 BOM (`\xEF\xBB\xBF`) agar karakter terbaca benar di Excel Windows.
- Kolom: `ID,Date,Type,Category,Note,Amount`
