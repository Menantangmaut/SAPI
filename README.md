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

## Checklist deployment produksi

Gunakan `.env` khusus server dan pastikan seluruh hal berikut sebelum membuka aplikasi ke pengguna:

- `APP_ENV=production` dan `APP_DEBUG=false`.
- `APP_URL` memakai alamat HTTPS yang benar; aktifkan TLS pada proxy/web server.
- `APP_KEY` dibuat secara acak dan disimpan sebagai secret server. Jangan menggantinya pada deployment berikutnya tanpa prosedur rotasi key.
- `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, dan `SESSION_SAME_SITE=lax`.
- Kredensial database berasal dari secret manager atau environment server, tidak disimpan dalam repository atau log.
- Import Excel memakai disk privat. Pastikan direktori `storage/app/private` tidak dipetakan ke web root; hanya aset logo yang memang publik berada pada disk publik.
- Siapkan backup database terenkripsi, batasi aksesnya, tetapkan retensi, dan lakukan uji pemulihan berkala.
- Simpan log di lokasi dengan akses terbatas dan retensi yang jelas. Jangan log password, token, session, atau isi credential sementara.
- Jalankan migration normal setelah backup dan peninjauan. Jangan memakai `migrate:fresh` atau `db:wipe` pada database berisi data.
- Pastikan direktori cache, session, dan log hanya dapat ditulis oleh account service yang diperlukan.

Checklist ini adalah panduan konfigurasi. Kondisi server produksi harus diverifikasi pada server tersebut dan tidak dapat disimpulkan dari `.env` lokal.
