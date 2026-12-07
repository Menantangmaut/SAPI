# SAPI — Sistem Absensi Pegawai Indonesia

SAPI adalah aplikasi internal untuk autentikasi administrator dan pegawai, pengelolaan akun, presensi harian, kalender kerja, rekap bulanan, laporan, dan simulasi peringkat presensi berbobot AHP. Login administrator menggunakan email; login pegawai menggunakan kode pegawai. Aplikasi tidak menyediakan registrasi publik.

## Teknologi

- Laravel 13 dan PHP 8.3+
- MySQL
- Blade, Tailwind CSS 4, Vite, dan JavaScript
- PHPUnit
- Laravel Boost untuk panduan pengembangan

## Persyaratan

- PHP 8.3 dengan ekstensi yang diperlukan Laravel dan `pdo_mysql`
- Composer 2
- Node.js dan NPM
- MySQL yang berjalan (Laragon dapat digunakan)

## Instalasi lokal

Jalankan perintah berikut dari direktori proyek:

```powershell
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
```

Jalankan `php artisan key:generate` hanya jika `APP_KEY` pada `.env` masih kosong. Jangan mengganti key yang sudah dipakai aplikasi.

Buat database bernama `sapi` melalui MySQL/Laragon, lalu sesuaikan `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` pada `.env`. Konfigurasi contoh menggunakan MySQL dan zona waktu `Asia/Jakarta`.

Jalankan migration tambahan secara normal. Perintah ini tidak menghapus tabel atau data yang sudah ada:

```powershell
php artisan migrate
```

Buat akun administrator secara interaktif. Kata sandi minimal 12 karakter, memakai huruf besar/kecil dan angka, dan tidak ditulis ke file atau disimpan dalam teks biasa:

```powershell
php artisan sapi:make-admin
```

Pasang dependency frontend dan buat asset:

```powershell
npm install
npm run build
```

Jalankan aplikasi:

```powershell
php artisan serve
```

Buka alamat lokal yang ditampilkan Artisan. Untuk pengembangan frontend dengan hot reload, jalankan `npm run dev` di terminal terpisah.

## Konfigurasi

Atur nama aplikasi, URL, zona waktu, dan koneksi database melalui `.env`. Jangan commit `.env` atau kredensial database. Jam masuk awal adalah 08.30 WIB. `.env.example` ditujukan untuk pengembangan lokal melalui HTTP; nilai APP_DEBUG di sana bukan konfigurasi produksi.

Database SQLite yang mungkin sudah ada di `database/database.sqlite` tidak dihapus. Pengaturan `.env` lokal diarahkan ke MySQL `sapi` dengan nilai default Laragon; `APP_KEY` dan nilai rahasia lain tetap dipertahankan. Sesuaikan kredensial bila konfigurasi MySQL lokal Anda berbeda.

## Struktur aplikasi

- `app/Http/Controllers` — alur administrator, pegawai, laporan, dan autentikasi
- `app/Http/Middleware` dan `app/Policies` — pembatasan akses berdasarkan role dan kepemilikan data
- `app/Services` — kalender kerja, import/export, rekap, dan perhitungan ranking
- `app/Models` dan `database/migrations` — model, relasi, constraint, serta audit trail
- `app/Console/Commands` — pembuatan administrator melalui console interaktif
- `resources/views` — halaman Blade untuk administrator dan pegawai
- `routes/web.php` — route login dan area terlindungi
- `tests/Feature` — pengujian autentikasi, otorisasi, presensi, rekap, laporan, dan ranking

## Role awal

- `administrator` mengakses dashboard administrator.
- `pegawai` mengakses dashboard pegawai.

Kedua dashboard dilindungi middleware server-side. Penolakan akses tetap berlaku meskipun URL dimasukkan secara langsung.

## Pemulihan akses administrator

SAPI tidak menyediakan endpoint lupa password administrator. Perintah `php artisan sapi:make-admin` membuat akun administrator tambahan; perintah ini tidak mereset password akun yang sudah ada. Jalankan hanya pada host aplikasi oleh operator yang diberi akses shell.

Sebelum pemulihan, verifikasi identitas pemohon melalui kanal resmi ITCOMM dan minta persetujuan penanggung jawab sistem. Catat nomor tiket, operator, pemberi persetujuan, waktu, dan administrator baru pada sistem tiket atau log operasional yang aksesnya dibatasi. Perintah juga menulis event log aplikasi berisi ID administrator, tanpa password atau credential. Jangan memasukkan password ke argumen shell, tiket, atau log; prompt password bersifat tersembunyi.

Setelah akun baru berhasil dibuat, verifikasi aksesnya melalui halaman login. Evaluasi akun lama melalui prosedur perubahan akun yang disetujui dan simpan keputusan pada tiket. Perintah tidak menghapus atau menonaktifkan akun lama secara otomatis.

## Workbook referensi privat

Provisioning akun membaca workbook roster dan ekspor XLSX membaca workbook template melalui disk Laravel `local`. Disk ini tidak memiliki URL publik dan `serve` dinonaktifkan. Root privat default adalah `storage/app/private`; atur `SAPI_PRIVATE_STORAGE_ROOT` ke absolute path lain bila directory itu berada pada volume privat yang persisten. Nilai kosong memakai root default.

Path di bawah ini relatif terhadap root tersebut dan dapat diganti tanpa perubahan source:

- `SAPI_ROSTER_WORKBOOK` — default `reference/roster.xlsx`.
- `SAPI_EXPORT_TEMPLATE_WORKBOOK` — default `reference/summary-template.xlsx`.

Roster harus berupa XLSX dengan sheet periode dan kolom yang dikenali oleh `AttendanceSummaryWorkbookReader`. Template ekspor harus berupa XLSX yang memiliki worksheet dan header sesuai kontrak `MonthlyAttendanceSummaryXlsxExportService`; service mempertahankan styling baris data/template yang ada. Error yang ditampilkan tidak memuat absolute path atau isi workbook.

### Pemasangan lokal

Atur environment sebelum Laravel dimulai, atau masukkan pengaturan berikut pada `.env` lokal yang tidak di-commit:

```dotenv
SAPI_PRIVATE_STORAGE_ROOT=
SAPI_ROSTER_WORKBOOK=reference/roster.xlsx
SAPI_EXPORT_TEMPLATE_WORKBOOK=reference/summary-template.xlsx
```

Buat root privat dan subdirectory `reference`, lalu pasang file yang sudah disetujui administrator data sesuai path relatif tersebut. Contoh PowerShell:

```powershell
$env:SAPI_PRIVATE_STORAGE_ROOT = 'C:\sapi-private'
$referenceDirectory = Join-Path $env:SAPI_PRIVATE_STORAGE_ROOT 'reference'
New-Item -ItemType Directory -Force $referenceDirectory | Out-Null
Copy-Item -LiteralPath '<approved-roster-source>' -Destination (Join-Path $referenceDirectory 'roster.xlsx')
Copy-Item -LiteralPath '<approved-template-source>' -Destination (Join-Path $referenceDirectory 'summary-template.xlsx')
```

Account service aplikasi memerlukan hak traverse/read pada workbook referensi dan hak write pada area upload privat yang dipakai fitur import. Batasi akses operator yang dapat mengganti workbook; jangan letakkan root di bawah `public`, `public/storage`, atau folder yang disajikan web server. Pada Windows, ACL sebaiknya memberi aplikasi read pada directory referensi dan write hanya pada subdirectory upload yang dibutuhkan.

### Pemasangan di server atau Railway

Pasang file secara manual melalui kanal operasional privat ke persistent storage yang aksesnya dibatasi. Untuk Railway, attach volume pada service dan isi `SAPI_PRIVATE_STORAGE_ROOT` dengan mount path yang dipilih pada Dashboard. Pastikan volume persisten pada restart/deployment dan dapat dibaca proses aplikasi; area upload privat memerlukan write access. Repository ini tidak menetapkan mount path, volume, atau konfigurasi service Railway.

Pada Linux, permission awal yang umum adalah directory privat `0750` dan workbook `0640`, dengan owner/group sesuai proses aplikasi. Sesuaikan ACL platform; aplikasi harus dapat traverse parent directories dan membaca file. Jangan membuat symbolic link ke `public`.

### Verifikasi dan penggantian

Jalankan test provisioning dan export yang memakai workbook sintetis untuk memverifikasi parser, template, unduhan, dan permission disk tanpa membuka data produksi:

```powershell
php artisan test tests/Feature/EmployeeAccountProvisioningTest.php
php artisan test tests/Feature/MonthlyAttendanceSummaryExportTest.php
php artisan test tests/Feature/PrivateWorkbookStorageTest.php
```

Pada staging, pasang fixture sintetis pada volume yang sama dan jalankan dua alur tersebut dengan database staging disposable; jangan menjalankan provisioning pada production untuk sekadar health check karena ia dapat membuat akun. Untuk memeriksa file yang dipasang secara manual, pastikan proses aplikasi dapat traverse parent directory dan membaca kedua file, kemudian gunakan staging untuk memvalidasi parsing roster dan unduhan XLSX.

Jika file hilang, root tidak ter-mount, permission tidak cukup, atau format tidak didukung, aplikasi menampilkan pesan aman yang meminta operator memeriksa konfigurasi dan file. Periksa keberadaan file, relative path, dan hak proses aplikasi melalui host storage. Saat mengganti workbook, validasi file pengganti pada staging, salin ke private storage, lalu ganti target secara terkontrol tanpa melewati Git. Perubahan nilai environment memerlukan config cache Laravel dibangun ulang; pergantian isi file pada path yang sama tidak memakai cache workbook di aplikasi.

## Checklist deployment produksi

Gunakan `.env` khusus server dan pastikan seluruh hal berikut sebelum membuka aplikasi ke pengguna:

- `APP_ENV=production` dan `APP_DEBUG=false`.
- `APP_URL` memakai alamat HTTPS yang benar; aktifkan TLS pada proxy/web server.
- `APP_KEY` dibuat secara acak dan disimpan sebagai secret server. Jangan menggantinya pada deployment berikutnya tanpa prosedur rotasi key.
- `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, dan `SESSION_SAME_SITE=lax`.
- Kredensial database berasal dari secret manager atau environment server, tidak disimpan dalam repository atau log.
- Import Excel dan workbook referensi memakai root disk `local` yang privat. Pastikan root yang dikonfigurasi tidak dipetakan ke web root; hanya aset logo yang memang publik berada pada disk publik.
- Siapkan backup database terenkripsi, batasi aksesnya, tetapkan retensi, dan lakukan uji pemulihan berkala.
- Simpan log di lokasi dengan akses terbatas dan retensi yang jelas. Jangan log password, token, session, atau isi credential sementara.
- Jalankan migration normal setelah backup dan peninjauan. Jangan memakai `migrate:fresh` atau `db:wipe` pada database berisi data.
- Pastikan direktori cache, session, dan log hanya dapat ditulis oleh account service yang diperlukan.

Checklist ini adalah panduan konfigurasi. Kondisi server produksi harus diverifikasi pada server tersebut dan tidak dapat disimpulkan dari `.env` lokal.
