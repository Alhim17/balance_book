# Menghubungkan BalanceBookFe ke Laravel (dev via USB)

Panduan singkat agar aplikasi Android (di HP fisik lewat **USB debugging**)
bisa mengakses backend Laravel yang berjalan di **localhost** mesin dev.

## Windows: satu perintah

Dari folder `BalanceBookFe`, jalankan:

```powershell
.\start-dev.cmd
```

Atau dari folder workspace `BalanceBook`:

```powershell
.\BalanceBookFe\start-dev.cmd
```

Perintah ini mencari PHP dan ADB, menjalankan Laravel di background dengan
`php artisan serve --host=0.0.0.0 --port=8000` bila port 8000 belum digunakan,
menunggu API siap, lalu mengaktifkan `adb reverse` untuk semua perangkat
berstatus `device`. Output dan error server baru disimpan di
`BalanceBookBe/storage/logs/usb-dev-server.out.log` dan
`BalanceBookBe/storage/logs/usb-dev-server.err.log`.

## TL;DR

```bash
# 1) Terminal A — jalankan Laravel (bind ke semua interface)
cd BalanceBookBe
php artisan serve --host=0.0.0.0 --port=8000

# 2) Terminal B — buat jembatan USB dari HP ke mesin dev
cd BalanceBookFe
./dev-reverse.sh          # setara: adb reverse tcp:8000 tcp:8000

# 3) Build & install app debug seperti biasa (Android Studio / ./gradlew installDebug)
```

Aplikasi build **debug** sudah diarahkan ke `http://localhost:8000/api/`
(lihat `BuildConfig.API_BASE_URL`), yang lewat `adb reverse` akan sampai ke
Laravel di mesin dev — **tanpa perlu WiFi/LAN**. IP LAN berubah-ubah tidak lagi
jadi masalah.

## Kenapa `adb reverse`?

`localhost` di dalam HP menunjuk ke HP itu sendiri, bukan ke komputer. `adb
reverse tcp:8000 tcp:8000` membuat port 8000 di HP **diteruskan melalui kabel
USB** ke port 8000 komputer. Ini cara paling andal untuk pengujian di HP fisik:

| Pendekatan | Bergantung WiFi? | Tahan ganti jaringan? | Perlu tahu IP dev? |
|---|---|---|---|
| `adb reverse` (dipakai sekarang) | Tidak | Ya | Tidak |
| IP LAN (mis. `192.168.1.5`) | Ya | Tidak | Ya |

## Konfigurasi base URL

`ApiClient` menentukan base URL (prioritas dari atas):

1. **Override runtime** — `ApiClient.setBaseUrlOverride(context, url)`
   (disimpan di SharedPreferences `balancebook_api`, berguna untuk uji cepat
   ganti host tanpa rebuild). Hapus dengan `ApiClient.clearBaseUrlOverride(context)`.
2. **Default build** — `BuildConfig.API_BASE_URL`:
   - `debug`   → `http://localhost:8000/api/` (untuk `adb reverse`)
   - `release` → URL produksi (atur di `app/build.gradle.kts`)

Nilai efektif bisa dibaca lewat `ApiClient.baseUrl`.

## Kalau ingin memakai IP LAN (tanpa kabel)

1. Cek IP mesin dev: `hostname -I` (mis. `192.168.1.5`).
2. Tambahkan IP itu ke `app/src/main/res/xml/network_security_config.xml`
   (atau set override runtime di atas).
3. Pastikan `php artisan serve --host=0.0.0.0` dan HP & komputer ada di WiFi
   yang sama.

## Troubleshooting

- **`adb: no devices`** → pastikan kabel USB terpasang dan *USB debugging*
  aktif di HP (Setelan → Opsi Pengembang). Cek dengan `adb devices`.
- **`Failed to connect to localhost:8000`** → pastikan Laravel berjalan dan
  `adb reverse --list` menampilkan `tcp:8000 tcp:8000`. Ulangi `./dev-reverse.sh`.
- **Reverse hilang setelah cabut-pasang kabel** → `adb reverse` ter-reset saat
  koneksi USB putus; jalankan ulang `./dev-reverse.sh`.
- **401 Unauthorized** → token sesi kosong/kedaluwarsa; login ulang di app.
- **Aplikasi tertutup sendiri saat koneksi putus/cabut-pasang kabel** → sudah
  diperbaiki. Sejak `BalanceBookApp` (crash guard) dipasang, error jaringan
  (`IOException`/`ConnectException`) tidak lagi mematikan proses; app tetap
  terbuka dan menampilkan pesan "Tidak bisa terhubung ke server...". Dashboard
  memakai `supervisorScope` supaya request yang gagal tidak menjatuhkan app.
  Kalau tetap crash, cari tag `AndroidRuntime` (bukan `BalanceBookApp`) di
  `adb logcat` — itu bug lain, bukan masalah jaringan.
