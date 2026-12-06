# Perbaikan Login Google (BalanceBook)

Status terakhir: **`code=10` = DEVELOPER_ERROR** — Google menolak login karena
sertifikat aplikasi (SHA-1) belum terdaftar di project OAuth, bukan karena kode aplikasi.

Bukti uji (HP Infinix X6855, build debug):

```
E/LoginActivity: Google sign-in gagal, code=10
```

## Sidik jari sertifikat yang harus didaftarkan

Build debug memakai keystore `~/.android/debug.keystore` (alias `AndroidDebugKey`).
Nilai untuk **mesin ini** (dapatkan ulang kapan saja dengan `./gradlew signingReport`):

| Tipe | Nilai |
|---|---|
| SHA-1 | `16:7A:57:EB:F6:C2:D9:46:28:DF:AD:63:D3:DE:88:D8:E9:71:D5:8A` |
| SHA-256 | `C2:BE:74:5D:24:9C:79:B2:73:BB:5B:F5:9E:48:FC:BB:E1:19:6C:19:07:0D:E3:09:30:F3:50:F4:60:EB:32:04` |

> Untuk build **release** (Play Store), daftarkan juga SHA-1 dari keystore release
> atau dari *App signing key* di Play Console. SHA-1 debug hanya berlaku untuk
> APK yang dipasang langsung dari Android Studio/Gradle.

## Cara 1 — lewat Firebase Console (paling mudah, sekaligus memperbarui google-services.json)

1. Buka <https://console.firebase.google.com> → project **`trashcare-2606b`**.
2. ⚙️ **Project settings** → tab **Your apps** → pilih app **`com.kelas.balancebook`**.
3. Klik **Add fingerprint**, tempel SHA-1 di atas (ulangi untuk SHA-256).
4. Di halaman yang sama, unduh **`google-services.json`** yang baru.
5. Timpa file `BalanceBookFe/app/google-services.json` dengan file baru itu.
6. Build & pasang ulang:
   ```bash
   cd BalanceBookFe
   ./gradlew installDebug
   ```

## Cara 2 — lewat Google Cloud Console (tanpa mengganti google-services.json)

1. Buka <https://console.cloud.google.com> → project **`trashcare-2606b`**.
2. **APIs & Services → Credentials**.
3. Pada **OAuth 2.0 Client IDs**, cari tipe **Android** untuk paket
   `com.kelas.balancebook` (client id berakhiran `...2vvnd...`).
4. **Add** SHA-1 di atas → **Save**. Propagasi 1–5 menit.

Selama masih ada di daftar, ulangi langkah yang sama persis untuk SHA-256.

## Yang sudah dibereskan di kode (tanpa perlu console)

- `LoginActivity`: error asli Google sekarang **tidak lagi tertutup** sebagai
  "dibatalkan". Sebelumnya `resultCode != RESULT_OK` diperiksa lebih dulu sehingga
  SEMUA kegagalan tampil sebagai "Login Google dibatalkan". Sekarang
  `ApiException` dibaca lebih dulu dan kode error diterjemahkan ke pesan yang
  menyebutkan penyebab + tindakan (10, 12500, 12501, 12502, 7, 8).
- Backend: `GOOGLE_WEB_CLIENT_ID` di `.env` sudah diisi (web client
  `986418745393-ke81l6ijbehk6ck4t7k7vmqp9lk1ann9.apps.googleusercontent.com`),
  sehingga `POST /api/google-login` memvalidasi `aud` id_token — token dari aplikasi
  lain tidak bisa dipakai untuk masuk ke akun BalanceBook.
- `POST /api/google-login` sudah: verifikasi token ke `oauth2.googleapis.com/tokeninfo`,
  cek `email_verified === 'true'`, buat user bila belum ada, lalu terbitkan token API.

## Cara memastikan sudah berhasil

1. Buka aplikasi → **Masuk → Google**.
2. Pilih akun. Bila berhasil: langsung masuk ke Beranda, dan di logcat muncul
   `OkHttpClient: <-- 200 OK .../api/google-login`.
3. Bila masih gagal, lihat pesan toast / logcat:
   - `code=10` → SHA-1 belum terdaftar (ulangi langkah di atas; pastikan APK yang
     dipasang ditandatangani dengan keystore yang SHA-1-nya didaftarkan).
   - `code=12500` → biasanya SHA-1 atau *OAuth consent screen* belum lengkap.
   - `Http 422 "Client Google tidak sesuai"` → `GOOGLE_WEB_CLIENT_ID` di backend
     berbeda dengan Web client yang dipakai aplikasi.

## Bantuan di dalam aplikasi (ditambahkan)

Bila Google menolak dengan `code=10`/`12500`, aplikasi kini menampilkan dialog
**"Aktifkan Login Google"** berisi:
- SHA-1 & SHA-256 **APK yang sedang terpasang** (dibaca dari sertifikat, lihat
  `util/AppSigningInfo.kt`), jadi nilainya selalu benar untuk build/keystore apa pun;
- tombol **Salin SHA-1** (langsung ke clipboard) dan **Buka Firebase**;
- langkah 1-2-3 yang sama seperti dokumen ini.

Bukti: `docs/shots/google_setup_dialog.png`.
