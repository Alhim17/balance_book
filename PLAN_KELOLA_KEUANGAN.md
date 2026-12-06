# Plan — Modul "Kelola Keuangan" di Admin Filament (BalanceBook)

Target: menambah satu halaman admin bergaya dashboard modern (clean, rounded, soft shadow)
yang menggabungkan **Form Catat Transaksi**, **Visualisasi Grafik**, dan **Riwayat Transaksi**
ke dalam panel Filament yang sudah ada (`/admin`), tanpa merusak kontrak API Android.

---

## 1. Keputusan teknis

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Integrasi | **Filament Custom Page** (`App\Filament\Pages\KelolaKeuangan`) + Blade view | Otomatis dapat auth panel, sidebar, topbar, dark mode, tema `theme.css` yang sudah ada |
| Interaktivitas | **Livewire 4.2** (sudah terpasang via Filament 5.4) | Simpan/edit/hapus/filter tanpa reload, tanpa JS state machine manual |
| Styling | **Tailwind v4** (utility di Blade) + CSS variable `--bb-admin-*` untuk warna | Warna otomatis ikut light/dark; layout pakai utility class |
| Charts | **Filament ChartWidget** (Chart.js sudah dibundel `vendor/filament/widgets`) | Tidak perlu CDN/asset baru; legend posisi kanan didukung `getOptions()` |
| Notifikasi | `Filament\Notifications\Notification` + banner inline | Feedback simpan/hapus konsisten dengan panel |
| Dompet | **Tabel baru `wallets`** + kolom `transactions.wallet_id` (nullable) | Belum ada konsep dompet di DB/API; nullable = API Android tetap jalan apa adanya |

### Non-goal (tidak dikerjakan di plan ini)
- Tidak mengubah `routes/api.php` / response JSON (kolom `wallet_id` hanya dibuat *opsional*).
- Tidak migrasi auth ke Sanctum, tidak menyentuh panel tenancy/RBAC.
- Tidak membuat CRUD Dompet sebagai resource terpisah (bisa fase lanjutan).

---

## 2. Perubahan skema data

```
wallets
  id, name (unique, 80), type (bank|cash|e_wallet), color (nullable), is_active (bool), timestamps

transactions
  + wallet_id  -> nullable FK -> wallets.id (nullOnDelete), after user_id
```
Seeder `WalletSeeder`: `Bank Utama` (bank), `Tunai` (cash), `E-Wallet` (e_wallet).

Relasi: `Transaction::wallet(): BelongsTo`, `Wallet::transactions(): HasMany`.

---

## 3. Wireframe halaman `/admin/kelola-keuangan`

```
┌───────────────────────────────────────────────────────────────────────────┐
│ HERO CARD  Kelola Keuangan                                                │
│  "Catat, pantau, dan rapikan arus kas BalanceBook dalam satu layar."      │
│  chip: Pemasukan bulan ini  +Rp x      chip: Pengeluaran bulan ini -Rp x   │
├──────────────────────────────────┬────────────────────────────────────────┤
│ CARD: Catat Transaksi Baru  (5/12)│ CARD: Alokasi Pengeluaran (7/12)      │
│  [ Pengeluaran | Pemasukan ]      │  ┌──────────┐                          │
│  Nominal (Rp)  1.250.000          │  │ doughnut │   legend kanan:        │
│  Keterangan    "Makan Siang..."   │  │          │   ● Belanja   42%      │
│  Kategori ▾    Dompet ▾           │  └──────────┘   ● Tagihan   28%      │
│  Tanggal ▾     Pengguna ▾         │                 ● Makanan   18%      │
│  [ ✓ Simpan Transaksi ] [Batal]   │                 ● Transportasi 12%  │
├──────────────────────────────────┴────────────────────────────────────────┤
│ CARD: Arus Kas — Pemasukan vs Pengeluaran (12/12)                          │
│  bar chart 6 bulan, hijau = pemasukan, merah = pengeluaran                 │
├───────────────────────────────────────────────────────────────────────────┤
│ CARD: Riwayat Transaksi                          Menampilkan 7 dari 7  [🗑]│
│  [🔍 Cari]  [Semua Tipe ▾] [Semua Dompet ▾] [Semua Kategori ▾]            │
│  (◯) Makan Siang        · Makanan · Tunai · 30 Nov   -Rp 45.000   ✎  🗑    │
│  (◯) Gaji Bulanan       · Gaji    · Bank  · 29 Nov   +Rp 8.500.000 ✎ 🗑    │
└───────────────────────────────────────────────────────────────────────────┘
```

### Design token (dari `theme.css` yang sudah ada)
- Canvas `#f4f8f5` · Surface `#ffffff` · Border `#e3ebe5` · Soft `#eaf5ed` · Muted `#68786d`
- Radius card `1.25rem`, input & tombol `0.875rem`, shadow `--bb-admin-shadow`
- Aksen: pemasukan/sukses `#16a34a`, pengeluaran/danger `#f43f5e`, info `#0ea5e9`, kategori ungu `#9333ea`, amber `#f59e0b`
- Dark mode otomatis via `:root.dark` (variable yang sama)

---

## 4. File yang dibuat / diubah

Baru:
1. `BalanceBookBe/database/migrations/2026_11_30_000100_create_wallets_table.php`
2. `BalanceBookBe/database/migrations/2026_11_30_000200_add_wallet_id_to_transactions_table.php`
3. `BalanceBookBe/app/Models/Wallet.php`
4. `BalanceBookBe/database/seeders/WalletSeeder.php`
5. `BalanceBookBe/app/Filament/Pages/KelolaKeuangan.php`
6. `BalanceBookBe/resources/views/filament/pages/kelola-keuangan.blade.php`
7. `BalanceBookBe/app/Filament/Widgets/KeuanganExpenseDonut.php`
8. `BalanceBookBe/app/Filament/Widgets/KeuanganCashflowBars.php`
9. `BalanceBookBe/tests/Feature/KelolaKeuanganTest.php`

Diubah:
10. `BalanceBookBe/app/Models/Transaction.php` — `wallet_id` fillable + relasi `wallet()`
11. `BalanceBookBe/resources/css/filament/admin/theme.css` — komponen `.bb-field`, `.bb-surface`, `.bb-chip`, dsb.
12. `BalanceBookBe/app/Filament/Resources/Transactions/Schemas/TransactionForm.php` — field Dompet
13. `BalanceBookBe/app/Filament/Resources/Transactions/Tables/TransactionsTable.php` — kolom + filter Dompet

---

## 5. Perilaku (state & aksi Livewire)

| State | Isi |
|---|---|
| `type` | `expense` (default) / `income` |
| `amount` + `amountDisplay` | digit murni + tampilan `1.250.000` (mask JS ringan, sinkron 2 arah) |
| `note`, `category`, `wallet_id`, `user_id`, `transaction_date` | field form |
| `editingId` | `null` = mode create, id = mode update |
| `search`, `filterType`, `filterWallet`, `filterCategory` | filter riwayat |
| `status` | banner sukses inline |

Aksi: `save()` (create/update + validasi), `edit(id)` (isi form + scroll), `cancelEdit()`,
`delete(id)`, `deleteAll()` (`wire:confirm`), `updatedType()` (reset kategori lintas tipe).
Setelah simpan/hapus → `dispatch('transaction-saved')` → kedua ChartWidget memanggil
`updateChartData()` supaya grafik ikut segar.

Validasi: `amount` required|numeric|min:1, `category` required, `transaction_date` required|date,
`user_id` required|exists:users,id, `wallet_id` nullable|exists:wallets,id, pesan error Bahasa Indonesia.

---

## 6. Fase kerja & kriteria terima

**Fase 1 — Data layer**
- [x] Migration + seeder jalan (`php artisan migrate --force`, `php artisan db:seed --class=WalletSeeder`)
- [x] `Transaction::wallet` relasi OK, API lama tetap membalas payload identik (kolom baru nullable)

**Fase 2 — Halaman & komponen**
- [x] Menu "Kelola Keuangan" muncul di grup "Keuangan" → `/admin/kelola-keuangan` (route terdaftar, HTTP 200)
- [x] Form: toggle tipe, mask nominal, kategori dinamis per tipe, simpan & update
- [x] Riwayat: cari + 3 filter, counter, edit, hapus satu, hapus semua (konfirmasi)
- [x] Grafik donut (legend kanan) + bar chart hijau/merah (data terbukti dari MySQL)

**Fase 3 — Polish & verifikasi**
- [x] `npm run build` sukses, kelas Tailwind baru (`xl:col-span-5/7`, `sm:p-6`, `gap-x-1.5`) ada di `theme-*.css`
- [x] `KelolaKeuanganTest` 7 test hijau; suite penuh 57 hijau + 1 gagal **pre-existing** (`SettingsTest::update dark mode`)
- [x] `./vendor/bin/pint --test app database tests` PASS

## 8. Status implementasi (30 Nov)

Halaman sudah live di `/admin/kelola-keuangan` dengan data contoh 7 transaksi
(`php artisan db:seed --class=DemoTransactionSeeder`).
Verifikasi yang **belum** dilakukan: pengecekan visual di browser (tidak ada akses
browser/screenshot di sesi ini) — mask nominal & layout perlu dilihat sekali secara manual.


---

## 7. Risiko & mitigasi

| Risiko | Mitigasi |
|---|---|
| `transactions.user_id` NOT NULL sementara spec form tidak menyebut user | Tambah select "Pengguna" di form (default = admin login / user pertama) |
| Data lama belum punya `wallet_id` | Kolom nullable; UI menampilkan "Tanpa Dompet" |
| Chart tidak refresh setelah simpan | Event `transaction-saved` → `updateChartData()` |
| Mask nominal bentrok dengan `wire:model` | Mask di sisi tampilan (`amountDisplay`), model tetap digit murni |
| Kelas Tailwind baru tidak ter-compile | `theme.css` sudah `@source resources/views/filament/**`; jalankan `npm run build` |

---

## 9. Palet "A — Modern Fintech" + polish dashboard (dipilih user)

### Token warna (light = Opsi A, dark = Opsi B)
| Token | Light | Dark |
|---|---|---|
| Canvas | `#F8FAFC` | `#0B1120` |
| Card/sidebar | `#FFFFFF` | `#1E293B` |
| Border | `#E2E8F0` | `#334155` |
| Aksen/primary | Teal `#0F766E` (`Color::Teal` di panel) | soft `rgb(15 118 110 / 12%)` |
| Teks sekunder | `#64748B` | `#94A3B8` |
| Pendapatan | `#10B981` (teks `#059669`) | idem |
| Pengeluaran | `#EF4444` | idem |
| Arus kas bersih | `#3B82F6` | idem |

### Perubahan yang dikerjakan
1. **KPI cards** (`AdminOverview` → widget custom + `resources/views/filament/widgets/admin-overview.blade.php`):
   - ikon chip bulat kanan atas dengan latar lembut per warna, border-left aksen 4px,
   - kartu **Arus Kas Bersih** dapat gradient biru + shadow lebih kuat (fokus utama),
   - nominal `bb-kpi-value` lebih besar & bold, label uppercase muted, meta "▲/▼ x% vs bulan lalu" (delta bulan sebelumnya dihitung di widget).
2. **Hierarki teks**: `.bb-kpi-value` `clamp(1.25–1.6rem)` bold + `tabular-nums`; `.bb-kpi-label` 0.76rem uppercase; `.bb-kpi-meta` redup.
3. **Charts**:
   - `CashflowChart` → **smooth area line** (`tension 0.4`, fill transparan emerald/merah, titik putih, tooltip index mode).
   - `ExpenseBreakdownChart` & `KeuanganExpenseDonut` → cincin lebih tipis (`cutout 74%`) + **total pengeluaran** ditampilkan di bawah judul (`.bb-donut-total`), warna kategori diselaraskan.
   - `KeuanganCashflowBars` (halaman Kelola Keuangan) tetap **grouped bar** hijau/merah sesuai spesifikasi awal.
4. **Kartu "Selamat datang"**: `AccountWidget` dilepas dari dashboard — identitas user & tombol keluar sudah ada di topbar (menu user), jadi grafik naik tanpa scroll.
5. Sidebar: item aktif berwarna teal + tebal; login page gradient ikut teal.

Catatan: label total *di tengah lubang donut* tidak bisa disuntik lewat `getOptions()` (Filament membangun konfigurasi Chart.js sendiri tanpa slot plugin). Solusi yang dipakai: total ditampilkan tebal tepat di atas donut. Kalau tetap ingin di tengah, perlu widget dengan view sendiri (~80 baris duplikat markup vendor).

---

## 10. Redesign light + dark (Iterasi 3)

### Light Mode (canvas #F8FAFC)
- Font panel: **Inter** (`->font('Inter')` di `AdminPanelProvider`).
- Banner sambutan ramping: `bb-banner` — eyebrow "Ringkasan keuangan", judul "Selamat datang, {nama}" warna `#1E293B`, tanggal di kanan (bukan kartu besar).
- 5 KPI cards: 5 kolom mulai `≥1536px`, 3+2 di 1400px, 1 kolom di mobile; ikon chip kanan atas (hijau = Income, merah = Expense, biru = Net Flow), border-left aksen, nominal bold.
- **Donut SVG** (`resources/views/filament/widgets/expense-donut-card.blade.php`): cincin 12px, segmen bergap, **total pengeluaran di tengah lubang**, legend kanan (nama, %, nominal). Tidak lagi memakai Chart.js → total center bisa presisi.
- Bar chart halaman Kelola Keuangan: kolom **deep teal `#0F766E`** (income) & coral `#EF4444` (expense).

### Dark Mode (canvas #0B1120, card #1E293B)
- Aksen **sky blue `#38BDF8`**: item sidebar aktif, kartu Net Flow (border + glow `0 14px 38px rgb(56 189 248 / 16%)`), ikon KPI dapat `box-shadow` glow via `color-mix`.
- Teks utama `#F8FAFC`, label `#94A3B8`.
- Hero/donut/legend punya varian warna dark sendiri.

### Verifikasi terukur (Chrome headless, DOM geometry)
| Cek | Light 1584px | Light 1384px | Dark 1384px | Mobile 500px |
|---|---|---|---|---|
| KPI cards / baris | 5 dalam 1 baris | 3 + 2 | 3 + 2 | bertumpuk |
| Total donut di tengah (inside chart box) | ✅ | ✅ | ✅ | ✅ |
| Overflow horizontal | tidak | tidak | tidak | tidak |
| Baris riwayat halaman | 7 | – | – | 7 |

Screenshot render statis: `docs/preview/dashboard-light.png`, `docs/preview/dashboard-dark.png`.

### Catatan
- Gradient emerald→teal pada kolom bar **tidak bisa** dikirim lewat `ChartWidget::getData()` (data diserialisasi `@js`, bukan fungsi JS), jadi kolom memakai warna solid teal.
- Font Inter diambil dari Google Fonts saat halaman dibuka; tanpa internet panel jatuh ke font sistem.

---

## 11. Iterasi 4 — Dashboard premium dark

### Token dark diganti (persis prompt)
| Token | Nilai |
|---|---|
| Canvas | `#0D1117` |
| Card / sidebar | `#161B22` |
| Border | `rgb(48 54 61 / 92%)` + hairline `inset 0 1px 0 rgb(255 255 255 / 4%)` |
| Shadow | `0 14px 34px rgb(0 0 0 / 45%)` |
| Aksen neon teal | `#2DD4BF` |
| Aksen electric blue | `#38BDF8` |
| Positif / negatif | `#34D399` / `#FB7185` |

### Bagian baru di dashboard
1. **Header** (`bb-dash-header`): eyebrow "Ringkasan keuangan", judul "Selamat datang, {nama}", **search input** (memfilter tabel transaksi di dashboard via event `dashboard-search`), tombol **Keluar** gradient teal → POST `filament.admin.auth.logout`.
2. **KPI cards**: label dinamis bulan (`Pendapatan (November)`), nominal bold, ikon glow.
3. **Grafik Pendapatan Dan Pengeluaran**: diganti dari Chart.js ke **kolom CSS gradient** — teal→emerald (pendapatan), sky→royal blue (pengeluaran), grid line translucent via `repeating-linear-gradient`, tooltip native `title`.
4. **Donut Alokasi Biaya**: total di tengah (sudah dari iterasi 3).
5. **Laporan Laba Rugi** (baru): tabel 3 bulan + baris Total, angka pendapatan/pengeluaran/laba berwarna.
6. **Data Transaksi Terbaru** (baru): tabel 8 baris (keterangan+kategori, pengguna, dompet, tanggal, nominal, badge **Selesai** hijau glow / **Terjadwal** amber, aksi ikon teal + hapus ber-konfirmasi), horizontal-scroll aman di mobile.

### Verifikasi geometri (Chrome headless, DOM measurement)
| Cek | Desktop 1584px | Mobile 500px |
|---|---|---|
| Header satu baris (search + Keluar sejajar) | ✅ h=82px | ✅ wrap rapi h=137px |
| KPI 5 kolom satu baris | ✅ 287px/kartu | ✅ bertumpuk |
| Kolom bar (12 batang) tidak melebihi plot | ✅ max 213px dari 240px | ✅ |
| Total donut di tengah | ✅ | ✅ |
| Overflow halaman | tidak (1569 ≤ 1584) | tidak (485 ≤ 500) |
| Tabel | scroll internal 1458/1458 | scroll internal 653/395 |

Screenshot: `docs/preview/dashboard-dark.png`, `docs/preview/dashboard-light.png`.

### Catatan
- `defaultThemeMode` masih **Light** (pilihan Anda pada iterasi 2). Untuk menjadikan dark sebagai default: `->defaultThemeMode(ThemeMode::Dark)` di `AdminPanelProvider`.
- Pencarian header hanya memfilter tabel "Data Transaksi Terbaru"; untuk cari global gunakan halaman Transactions.

---

## 12. Perbaikan jarak kartu KPI ("terlalu berdempetan")

**Masalah:** pada 1536–1800px kelima kartu dipaksa satu baris (~287px/kartu) dengan gap 16px, sehingga label & nominal terasa sesak.

**Perbaikan**
1. Grid kartu dipindah ke CSS sendiri (`.bb-kpi-grid`), bukan utility Tailwind, supaya urutan media query deterministik:
   - `<640px` 1 kolom · `≥640px` 2 kolom · `≥1024px` 3 kolom · `≥1800px` 5 kolom.
2. Gap 1.25rem → **1.35rem** di layar besar.
3. Kartu lebih lega: padding `1.3rem 1.45rem`, `min-height: 8.25rem`, jarak label→nominal 0.6rem, chip ikon 2.5rem, nominal `clamp(1.35–1.75rem)`.
4. Kartu **Arus Kas Bersih** melebar 2 kolom (`.bb-kpi--span-2`) di layout 2/3 kolom agar baris tidak menyisakan lubang; kembali 1 kolom saat 5 kolom.

**Hasil ukur (lebar kartu / gap horizontal)**
| Viewport | Kolom | Lebar kartu | Gap |
|---|---|---|---|
| 768 | 2 | 342px | 20px |
| 1366 | 3 | 420px | 21px |
| 1440 | 3 | 444px | 22px |
| 1600 | 3 | 486px | 21px |
| 1920 | 5 | 283px | 21px |
| 500 | 1 | 437px | – |

Tidak ada overflow horizontal di semua lebar. Screenshot: `docs/preview/dashboard-kpi-spacing.png`.

---

## 13. Dashboard dijadikan dark premium sebagai default

Perubahan:
1. `AdminPanelProvider`: `->defaultThemeMode(ThemeMode::Dark)` — halaman `/admin` langsung tampil gelap.
   (Tema terakhir yang dipilih user disimpan di `localStorage['theme']`, jadi kalau browser Anda pernah menyimpan `light`, klik toggle tema sekali. `localStorage.removeItem('theme')` juga bisa.)
2. **Nominal KPI dibuat putih** (`#F8FAFC` + glow halus) sesuai prompt "large, clear white currency figures"; warna hijau/merah tetap dipakai pada ikon glow, meta delta, dan angka tabel.
3. Total donut di tengah diperbesar & putih; `.fi-section`, `.fi-topbar`, `.fi-sidebar`, `.fi-ta-ctn` dipaksa memakai `--bb-admin-surface` (`#161B22`) dengan border hairline + shadow luminous.

Verifikasi shell panel asli (Chrome headless, CSS asset dimuat, setelah JS tema jalan):
| Properti | Nilai terukur |
|---|---|
| class `<html>` | `fi dark` |
| body background | `rgb(13, 17, 23)` = #0D1117 |
| sidebar / topbar | `rgb(22, 27, 34)` = #161B22 |
| body color | `rgb(255, 255, 255)` |

Verifikasi widget: 5 KPI (486px di 1600px, gap 21px), 12 batang ≤ plot, total donut di tengah, tabel tanpa overflow (`docs/preview/dashboard-dark.png`).

---

## 14. Koreksi layout sesuai referensi (kartu 5 kolom + header brand/profil)

**Masalah aktual yang Anda laporkan**
- Kartu statistik menumpuk / tidak 5 kolom dalam satu baris.
- Label terpotong ("PENDAPATA (NOVEMBER") dan nominal terpotong ("Rp 10.25").
- Header masih kotak besar berisi sapaan + search + Keluar; judul halaman "Dasbor".

**Perbaikan**
1. **Grid 5 kolom**: `.bb-kpi-grid` = 1 → 2 (≥480px) → 3 (≥768px) → **5 kolom (≥1024px)**; gap 0.85–1rem di layout 5 kolom.
2. **Anti-terpotong**: kartu diberi `container-type: inline-size` dan ukuran teks memakai `cqw` —
   - label: `clamp(0.58rem, 3.2cqw, 0.72rem)`, boleh wrap,
   - nominal: `clamp(0.92rem, 7.6cqw, 1.5rem)` + `white-space: nowrap`,
   - ikon: `clamp(1.6rem, 11cqw, 2.2rem)`.
   Jadi nominal selalu utuh walau kartu menyempit.
3. **Header baru** (`.bb-topbar`): kiri = ikon + "BalanceBook Admin" + subjudul tanggal; kanan = avatar inisial + "Selamat datang / {nama}" + tombol **Keluar** (POST logout). **Search bar dihapus** dari header.
4. Judul bawaan Filament ("Dasbor") disembunyikan khusus halaman dashboard lewat `renderHook(HEAD_END)` → `<style>.fi-header{display:none}</style>` hanya saat `routeIs('filament.admin.pages.dashboard')`.
5. **Variasi warna kartu**: Pendapatan = gradient hijau tua + border hijau; Pengeluaran = gradient coklat/merah lembut + border; Pengguna = tint teal; Net = tint biru; Transaksi = abu gelap polos.
6. Label bulan disingkat (`Pendapatan (Nov)`) agar tidak melipat di kartu sempit.

**Verifikasi ukur (Chrome headless, isi konten tanpa sidebar)**
| Lebar konten | Susunan | Lebar kartu | Nominal utuh? |
|---|---|---|---|
| 1600 | 5 dalam 1 baris (y sama) | 309px | ✅ semua |
| 1400 | 5 dalam 1 baris | 269px | ✅ |
| 1200 | 5 dalam 1 baris | 229px | ✅ |
| 1060 | 5 dalam 1 baris | 201px | ✅ |
| 900 | 3 + 2 | 272px | ✅ |
| 760 | 2 + 2 + 1 | 346px | ✅ |
| 500 | 2 + 1 | 224px | ✅ |

Pengecekan per kartu: `scrollWidth <= clientWidth` untuk label & nominal **dan** `right` nominal masih di dalam kartu — tidak ada teks terpotong di semua lebar.
Header: brand & profil sejajar satu baris (Δy = 0, tinggi 73px). Judul bawaan: `display:none`, `mainTop` = 64px.

Screenshot: `docs/preview/dashboard-kpi-row.png`.

---

## 15. Akar masalah "kartu menumpuk" (fix sebenarnya)

**Penyebab ditemukan** (diukur pada HTML dashboard asli, bukan preview widget):
`resources/views/filament/widgets/admin-overview.blade.php` tidak dibungkus `<x-filament-widgets::widget>`,
sehingga `$columnSpan = 'full'` tidak pernah diterapkan. Widget hanya menempati **1 dari 2 kolom**
grid dashboard Filament → area tersedia 596px → grid KPI jatuh ke 2 kolom (kartu 291px), label
"PENDAPATAN (NOVEMBER)" melipat & terpotong.

**Perbaikan**
1. Bungkus blade widget dengan `<x-filament-widgets::widget>` → `--col-span-lg: 1 / -1` berlaku,
   area menjadi 1216px.
2. Grid KPI kini memakai **container query** pada `.bb-dash-shell` (bukan hanya media query viewport):
   - area ≥ 940px → **5 kolom** (gap 0.8rem)
   - 620–940px → 3 kolom
   - < 620px → 2 kolom
   Media query viewport tetap ada sebagai fallback browser lama.
3. Semua widget dashboard di-set `protected static bool $isLazy = false` → dirender server-side,
   tidak ada placeholder "8rem" lagi (first paint langsung lengkap, dan bug layout seperti ini
   tidak lagi tersembunyi di balik lazy load).

**Verifikasi pada dashboard asli (`/admin`, HTML server + CSS ter-build)**
| Viewport | Area konten | Kolom KPI | Lebar kartu | Nominal utuh |
|---|---|---|---|---|
| 1600 | 1280px | **5** | 233px | ✅ |
| 1366 | 1280px | **5** | 233px | ✅ |
| 1116 (≈1366 + sidebar 250) | 1085px | **5** | 194px | ✅ |
| 1030 | 999px | **5** | 180px | ✅ |
| 420 (mobile) | 485px | 2 | 219px | ✅ |

Pengecekan: semua kartu `y` identik (satu baris), `scrollWidth ≤ clientWidth` untuk label & nominal,
judul bawaan `display:none`, brand & profil sejajar (`topbarSameRow: true`), tidak ada overflow.
Screenshot: `docs/preview/dashboard-real-panel.png`.
