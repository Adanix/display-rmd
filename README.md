# MDIS — Masjid Display & Information System

**MDIS (Masjid Display & Information System)** adalah aplikasi web produksi berbasis **Laravel 13** untuk menampilkan informasi masjid secara terpusat pada layar televisi besar (16:9, baseline 1920×1080 / 4K) sekaligus menyediakan **Dashboard Admin** yang responsif untuk pengelolaan konten, jadwal sholat, keuangan masjid, program musiman, dan perangkat TV.

Aplikasi ini dirancang khusus untuk operasional masjid nyata: tampilan publik langsung aktif di halaman utama (`/`), pembaruan snapshot berlangsung hampir *realtime* tanpa muat ulang manual, jadwal sholat terintegrasi dengan **API KHGT Muhammadiyah**, catatan kas bersifat *immutable* (tidak dapat diubah/dihapus diam-diam setelah diposting), serta otorisasi berbasis peran (RBAC).

---

## Fitur Utama

### 1. TV Display Publik & Player Terpasangkan
- **Tampilan Langsung di Root (`/`):** Layar TV dapat langsung membuka URL utama tanpa memerlukan kode *pairing*.
- **Pembaruan Hampir Realtime & Mode Offline:** Klien TV memantau versi snapshot melalui `/display/version` dan mengambil payload dengan `ETag` di `/display/snapshot`, serta menyimpan snapshot dan media di cache lokal agar tampilan tetap berjalan saat koneksi internet terputus sementara.
- **Perangkat TV Terpasangkan (`/tv/pair`, `/tv/player`, `/api/v1/tv/*`):** Mendukung pendaftaran perangkat TV memakai kode *pairing* sementara (TTL 5 menit), autentikasi token perangkat (`tv.device`), laporan *heartbeat*, *acknowledgement*, halaman diagnostik (`/tv/diagnostics`), dan pencabutan akses perangkat (*revoke*).
- **Kontrol Siaran Langsung:** Publikasi snapshot seketika (*Publish Now*), jeda/lanjutkan rotasi (*toggle pause*), lompat slide (*skip slide*), pengaturan visibilitas & urutan slide, teks berjalan (*running text*), serta **Emergency Override** untuk pengumuman darurat berbatas waktu.
- **Katalog Slide Terstruktur (11 Jenis Slide Aktif):** Mendukung `friday_schedule` (Jadwal Jumat), `finance_balance` (Rekap Saldo), `finance_summary` (Laporan Keuangan 5 Pemasukan & 5 Pengeluaran), `kultum_malam_ahad`, `kultum_jumat_pagi`, `phbi_countdown`, `gallery` (Poster 3:4 & Video), `ramadan_tarawih`, `ramadan_kuliah_subuh`, `ramadan_buka_bersama`, dan `serambi_booking`.

### 2. Mode Sholat Otomatis & Integrasi KHGT Muhammadiyah
- **State Machine Waktu Sholat:** Beralih otomatis antar status:
  - `NORMAL`
  - `PRE_ADHAN`
  - `ADHAN`
  - `IQAMAH`
  - `SALAH_DIM` (layar redup saat sholat berjamaah)
  - `JUMUAH_KHUTBAH`
  - `JUMUAH_DIM`
- **Sinkronisasi KHGT (`https://api-khgt.muhammadiyah.or.id`):** Mengambil jadwal sholat berdasarkan koordinat masjid, kalender Hijriah harian/tahunan, pencarian lokasi, dilengkapi *retry* otomatis, log sinkronisasi (`IntegrationSyncLog`), serta opsi *override* jadwal per tanggal oleh admin berwenang.

### 3. Keuangan Masjid Immutabel & Rekap Saldo
- **Buku Kas Audit-Ready:** Entri kas berstatus draf dapat disunting sebelum diposting; entri yang sudah berstatus *posted* bersifat **immutable** dan hanya dapat dikoreksi melalui entri pembalikan (*reversal*) yang tercatat di audit log.
- **8 Pos Dana Default (`DefaultFundAccountSeeder`):**
  - `KAS-OPS` — Kas Operasional / Takmir
  - `KAS-PEMB` — Kas Pembangunan / Renovasi
  - `KAS-SOS` — Kas Sosial / Santunan
  - `ZISWAF` — ZISWAF
  - `RAM-BUKA` — Infak Buka Bersama Ramadhan
  - `RAM-TARAWIH` — Infak Tarawih Ramadhan
  - `INFAK-JUMAT` — Infak Jumat
  - `ZAKAT-FITRAH` — Zakat Fitrah
- **Rekap Saldo & Laporan Publik TV:** Pengelolaan rekap saldo bulanan perpetual (`FinanceAnnualSummary`) dan laporan periode (`FinanceReport`), dengan isolasi pos dana privat (`show_on_tv = false`) agar tidak ikut tampil di layar TV publik.

### 4. Manajemen Konten, Pustaka Media, Booking Serambi & Program Musiman
- **Jadwal Jumat & Kultum:** Pengelolaan roster petugas khutbah/imam Jumat serta jadwal penceramah Kultum Malam Ahad dan Kultum Jumat Pagi.
- **Booking Serambi Masjid:** Formulir publik tanpa login (`/booking-serambi`) dengan moderasi persetujuan Takmir secara baku (`serambi_auto_approve_public = false`) sebelum tampil di TV, anti-bentrok jadwal/area, dan tampilan kontak narahubung WhatsApp.
- **Pustaka Media Privat:** Unggahan poster/gambar (`jpeg`, `png`, `webp`), logo (`png`, `webp`), kwitansi privat (`receipt`), dan video (`mp4`) disimpan di disk privat dan disajikan ke TV melalui URL bertanda tangan (`/display/media/{media}/{variant?}` atau `/tv/media/{media}/{variant?}`).
- **Program Musiman:** Pengelolaan musim **Ramadhan** (sinkronisasi KHGT, jadwal Tarawih, Kuliah Subuh, dan Buka Bersama Jumat) serta hitung mundur **PHBI**.

### 5. Keamanan & RBAC (Role-Based Access Control)
- **Tanpa Registrasi Mandiri:** Rute `/login` diakses secara manual; tidak ada halaman pendaftaran publik. Akun dikelola oleh Super Admin atau command CLI.
- **4 Peran & 31 Izin Granular (`RbacSeeder`):**
  - `super_admin` — Akses penuh profil masjid, pengguna, perangkat TV, konten, keuangan, dan sistem.
  - `admin_takmir` — Operasional masjid, jadwal Jumat, playlist, tampilan TV, persetujuan konten/media, dan program musiman.
  - `treasurer` — Buku kas, pos dana, laporan keuangan, serta verifikasi QRIS/rekening donasi.
  - `content_editor` — Penyusunan draf kegiatan, pengumuman, materi edukasi, dan unggahan media.
- **Proteksi Tambahan:** Security headers middleware, rate limiting per fitur (`login`, `tv-pairing`, `tv-api`, `finance-post`, `emergency-override`), batas panjang kata sandi minimal 12 karakter, *idle/absolute session timeout*, audit log lengkap, serta dukungan dwibahasa UI (`id` default, `en` opsional).

---

## Arsitektur & Alur Data

```mermaid
flowchart LR
    Admin["Admin Dashboard (/admin)"] --> Backend["Laravel 13 Backend + MySQL"]
    Scheduler["Scheduler & Queue Jobs"] --> Backend
    KHGT["API KHGT Muhammadiyah"] --> Scheduler
    Backend --> Snapshot["Display Snapshot + Cache"]
    Snapshot --> PublicTV["TV Publik (/)"]
    Snapshot --> PairedTV["TV Terpasangkan (/tv/player & /api/v1/tv)"]
    Backend --> Audit["Audit Log & Media Privat"]
```

---

## Teknologi yang Digunakan

| Lapisan | Teknologi & Versi |
|---|---|
| Bahasa & Runtime | PHP `^8.3` |
| Framework Backend | Laravel Framework `^13.17`, Laravel Tinker `^3.0` |
| Database | MySQL / MariaDB |
| Frontend & Styling | Blade Templates, Tailwind CSS `^4.0.0` (`@tailwindcss/vite`), Alpine.js `^3.17.6` |
| Bundler & Font | Vite `^8.0.0`, `laravel-vite-plugin` `^3.1` (`Atkinson Hyperlegible`, `Noto Naskh Arabic`) |
| Pengujian & Kualitas Kode | PHPUnit `^12.5.12`, Laravel Pint `^1.27`, Mockery `^1.6`, Faker `^1.23` |

---

## Struktur Direktori Penting

```text
├── app/
│   ├── Console/Commands/       # Command CLI (masjid:admin:create)
│   ├── Enums/                  # Enum status perangkat, keuangan, kultum, mode sholat, serambi
│   ├── Events/                 # Event snapshot published dan emergency override
│   ├── Http/
│   │   ├── Controllers/        # Controller Admin, Auth, Publik, dan TV
│   │   ├── Middleware/         # RBAC, active user, mosque member, tv.device, locale, security headers
│   │   └── Requests/Tv/        # Validasi payload pairing, heartbeat, acknowledgement
│   ├── Jobs/                   # SyncPrayerSchedules, SyncMosqueWeather, ExpirePublishedContent, PurgeExpiredPairingCodes
│   ├── Models/                 # Model Eloquent (Mosque, PrayerSchedule, DisplaySnapshot, FinanceEntry, dll.)
│   ├── Policies/               # Otorisasi model
│   ├── Providers/              # AppServiceProvider & rate limiter
│   ├── Services/               # Logika bisnis (Display, Prayer/KHGT, Finance, Media, Audit, Health, Tv)
│   └── Support/                # Clock, HtmlSanitizer, IdrFormatter, MosqueTimezone
├── config/masjid.php           # Konfigurasi inti MDIS (KHGT, sholat, display, media, keamanan)
├── database/
│   ├── factories/              # Factory untuk pengujian
│   ├── migrations/             # Skema tabel lengkap
│   └── seeders/                # RbacSeeder, DefaultFundAccountSeeder, DummyTestingDataSeeder + assets/
├── lang/                       # Terjemahan Bahasa Indonesia (id) dan Inggris (en)
├── resources/
│   ├── css/                    # app.css (admin) & tv.css (display TV)
│   ├── js/                     # app.js, tv-player.js, dan modul client snapshot/media-cache/prayer-state-machine
│   └── views/                  # Tampilan Blade admin, auth, komponen UI, layout, dan TV player
├── routes/
│   ├── web.php                 # Route publik (/), auth, TV player, dan dashboard admin
│   ├── api.php                 # API perangkat TV (/api/v1/tv/*)
│   └── console.php             # Jadwal tugas otomatis Laravel Scheduler
└── tests/                      # Unit & Feature test (PHPUnit + fixtures KHGT)
```

---

## Kebutuhan Sistem

- **PHP** `>= 8.3` dengan ekstensi: `curl`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `zip`
- **Composer**
- **Node.js** & **NPM**
- **MySQL** atau **MariaDB**

---

## Panduan Instalasi (Lokal / Pengembangan)

1. **Clone repositori dan masuk ke direktori proyek:**
   ```bash
   git clone https://github.com/Adanix/display-rmd.git
   cd display-rmd
   ```

2. **Instal dependensi PHP dan JavaScript:**
   ```bash
   composer install
   npm install
   ```

3. **Salin berkas konfigurasi lingkungan dan buat `APP_KEY`:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   *(Di PowerShell Windows, gunakan `Copy-Item .env.example .env`).*

4. **Sesuaikan `.env` untuk lingkungan lokal:**
   Atur koneksi database MySQL (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), `APP_URL`, serta untuk pengembangan HTTP lokal tanpa HTTPS setel:
   ```env
   APP_ENV=local
   APP_DEBUG=true
   SESSION_SECURE_COOKIE=false
   ```

5. **Jalankan migrasi database:**
   ```bash
   php artisan migrate
   ```

6. **Isi data awal atau data dummy pengujian (lihat bagian di bawah), lalu build aset frontend:**
   ```bash
   npm run build
   ```

7. **Jalankan aplikasi:**
   - Untuk development:
     ```bash
     composer run dev
     ```
     Atau jalankan terpisah `php artisan serve` dan `npm run dev`.
   - Buka `http://127.0.0.1:8000` untuk melihat **TV Display Publik**, atau `http://127.0.0.1:8000/login` untuk masuk ke **Dashboard Admin**.

---

## Data Dummy & Akun Testing (Non-Production)

Repositori menyediakan `DummyTestingDataSeeder` beserta aset contoh di `database/seeders/assets/` (logo masjid, foto galeri, poster kajian, dan QRIS contoh non-scannable) untuk kebutuhan pengembangan dan pengujian tampilan TV secara penuh:

```bash
php artisan db:seed --class=DummyTestingDataSeeder
```

> **Peringatan Penting:** `DummyTestingDataSeeder` memblokir eksekusi secara otomatis apabila `APP_ENV=production` (`RuntimeException`). Jangan pernah menggunakan akun atau data dummy di lingkungan produksi.

Akun pengujian yang dibuat oleh `DummyTestingDataSeeder` untuk masjid contoh **Masjid Al-Ikhlas Karangkajen**:

| Peran | Nama | Email | Password |
|---|---|---|---|
| `super_admin` | H. Ahmad Fauzi (Super Admin) | `admin@masjid-alikhlas.test` | `MasjidTesting#2026` |
| `admin_takmir` | Budi Santoso (Takmir) | `takmir@masjid-alikhlas.test` | `TakmirTesting#2026` |
| `treasurer` | H. Hendra Gunawan (Bendahara) | `bendahara@masjid-alikhlas.test` | `BendaharaTest#2026` |
| `content_editor` | Siti Aminah (Editor Konten) | `editor@masjid-alikhlas.test` | `EditorTesting#2026` |

---

## Provisioning Admin Awal (Produksi)

Untuk instalasi produksi bersih (tanpa data dummy), jalankan seeder RBAC & pos dana dasar atau langsung gunakan command `masjid:admin:create`:

```bash
php artisan migrate --force
php artisan masjid:admin:create \
  --name="Nama Super Admin" \
  --email="admin@masjid-anda.org" \
  --mosque-name="Masjid Utama" \
  --mosque-address="Alamat Singkat Masjid" \
  --timezone="Asia/Jakarta"
```

Atau jalankan `php artisan masjid:admin:create` tanpa opsi `--password` agar kata sandi (minimal 12 karakter) diminta secara aman melalui prompt tanpa tercatat di riwayat shell/log. Opsi `--idempotent` dapat ditambahkan jika ingin mengaitkan ulang pengguna yang sudah ada.

---

## Scheduler & Queue

Aplikasi mendefinisikan 4 job terjadwal di `routes/console.php`:

| Job | Jadwal | Fungsi |
|---|---|---|
| `SyncPrayerSchedules` | Harian pukul `02:00` (zona waktu masjid) | Sinkronisasi jadwal sholat & kalender Hijriah dari KHGT |
| `SyncMosqueWeather` | Setiap 5 menit | Sinkronisasi prakiraan cuaca BMKG / Open-Meteo |
| `ExpirePublishedContent` | Setiap menit | Menarik emergency override kadaluarsa & menyegarkan snapshot saat jadwal tayang/selesai berubah |
| `PurgeExpiredPairingCodes` | Setiap jam | Membersihkan kode *pairing* TV yang sudah kedaluwarsa |

Pada server produksi, pastikan cron menjalankan Laravel Scheduler setiap menit serta worker queue aktif bila `QUEUE_CONNECTION=database`:

```cron
* * * * * cd /path/to/display-rmd && php artisan schedule:run >> /dev/null 2>&1
```

```bash
php artisan queue:work --tries=3
```

---

## Peta Route Utama

| Area | Endpoint | Keterangan |
|---|---|---|
| TV Publik | `GET /` | Halaman display TV langsung (tanpa pairing) |
| Polling Display | `GET /display/version`, `GET /display/snapshot` | Metadata versi & payload snapshot (`ETag` + *rate limit*) |
| Lokalisasi | `POST /locale` | Pengubah bahasa UI (`id` / `en`) |
| Autentikasi Admin | `GET/POST /login`, `POST /logout`, `GET/POST /forgot-password`, `GET/POST /reset-password/{token}` | Login manual dan reset password |
| TV Terpasangkan | `GET/POST /tv/pair`, `GET /tv/player`, `GET /tv/diagnostics`, `GET /tv/media/{media}/{variant?}` | Pairing, player perangkat, diagnostik, dan streaming media bertanda tangan |
| API Perangkat TV | `POST /api/v1/tv/pair`, `GET /api/v1/tv/bootstrap`, `GET /api/v1/tv/snapshot`, `POST /api/v1/tv/heartbeat`, `POST /api/v1/tv/acknowledgements`, `POST /api/v1/tv/unpair` | Endpoint JSON perangkat TV |
| Dashboard Admin | `GET /admin`, `/admin/display/*`, `/admin/prayer/*`, `/admin/friday-schedules/*`, `/admin/events/*`, `/admin/announcements/*`, `/admin/education/*`, `/admin/media/*`, `/admin/finance/*`, `/admin/ramadan/*`, `/admin/qurban/*`, `/admin/devices/*`, `/admin/users/*`, `/admin/mosque-profile`, `/admin/settings`, `/admin/audit-logs`, `/admin/system/health` | Seluruh modul manajemen takmir, keuangan, konten, dan perangkat |
| Health Check | `GET /up` | Status kesehatan dasar aplikasi |

---

## Referensi Variabel Lingkungan Penting

Lihat `.env.example` untuk daftar lengkap. Beberapa variabel kunci spesifik MDIS:

| Variabel | Default (`.env.example`) | Keterangan |
|---|---|---|
| `MASJID_DEFAULT_LOCALE` | `id` | Bahasa default aplikasi (`id` atau `en`) |
| `MASJID_DEFAULT_TIMEZONE` | `Asia/Jakarta` | Zona waktu IANA default |
| `MASJID_APP_VERSION` | `1.0.0` | Versi aplikasi yang dikirim ke payload TV |
| `MASJID_MIN_TV_VERSION` | `1.0.0` | Versi minimum klien TV yang didukung |
| `MASJID_MEDIA_DISK` | `local` | Disk penyimpanan aset media (`local` privat) |
| `MASJID_SESSION_IDLE_MINUTES` | `30` | Batas waktu *idle* sesi admin (menit) |
| `MASJID_SESSION_ABSOLUTE_HOURS` | `12` | Batas maksimal durasi sesi admin (jam) |
| `SESSION_SECURE_COOKIE` | `true` | Setel `false` hanya saat pengembangan HTTP lokal |
| `KHGT_API_BASE_URL` | `https://api-khgt.muhammadiyah.or.id` | Base URL API KHGT Muhammadiyah |
| `KHGT_PRELOAD_DAYS` | `90` | Jumlah hari ke depan untuk preload jadwal sholat |

---

## Pengujian & Pemformatan Kode

Konfigurasi `phpunit.xml` menggunakan koneksi MySQL dengan database `display_test` (`DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_USERNAME=root`). Pastikan database `display_test` sudah dibuat sebelum menjalankan test suite:

```bash
php artisan test --compact
```

Untuk memformat kode PHP sesuai standar Laravel Pint:

```bash
vendor/bin/pint --dirty --format agent
```

---

## Ruang Lingkup & Catatan Keamanan

- **Ruang lingkup yang dikecualikan:** Aplikasi ini tidak menyediakan pendaftaran akun mandiri, jadwal Imam Rawatib harian per waktu sholat, maupun modul Takjil terpisah.
- **Kerahasiaan:** Jangan pernah menyimpan `.env`, kunci privat, maupun isi `storage/app/private/` dan `storage/logs/` ke dalam kontrol versi Git.

---

## Lisensi

Proyek ini menggunakan lisensi [MIT](https://opensource.org/licenses/MIT) sebagaimana tercantum pada `composer.json`.
