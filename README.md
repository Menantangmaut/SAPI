# SAPI — Sistem Absensi Pegawai Indonesia

SAPI adalah fondasi aplikasi web untuk mengelola akses pengguna dan menyiapkan pencatatan kehadiran pegawai dalam satu perusahaan. Tahap pertama menyediakan autentikasi, pemisahan akses administrator dan pegawai, profil dasar pegawai, serta dashboard awal. Modul pencatatan presensi dan pemeringkatan AHP dikembangkan pada tahap selanjutnya.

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

Atur nama aplikasi, URL, zona waktu, dan koneksi database melalui `.env`. Jangan commit `.env` atau kredensial database. Jam masuk awal ditampilkan sebagai 08.30 WIB. Registrasi publik tidak tersedia; akun pengguna dibuat oleh administrator setelah fitur pengelolaan pegawai dikembangkan.

Database SQLite yang mungkin sudah ada di `database/database.sqlite` tidak dihapus. Pengaturan `.env` lokal diarahkan ke MySQL `sapi` dengan nilai default Laragon; `APP_KEY` dan nilai rahasia lain tetap dipertahankan. Sesuaikan kredensial bila konfigurasi MySQL lokal Anda berbeda.

## Struktur awal

- `app/Http/Controllers/Auth` — alur login dan logout berbasis session
- `app/Http/Middleware` — pembatasan akses berdasarkan role
- `app/Http/Requests/Auth` — validasi dan autentikasi login
- `app/Models` — pengguna dan profil pegawai
- `app/Console/Commands` — pembuatan administrator pertama
- `database/migrations` — schema pengguna, role, dan profil pegawai
- `resources/views` — halaman login dan dashboard Blade
- `routes/web.php` — route publik dan area terlindungi
- `tests/Feature` — pengujian autentikasi dan batas akses

## Role awal

- `administrator` mengakses dashboard administrator.
- `pegawai` mengakses dashboard pegawai.

Kedua dashboard dilindungi middleware server-side. Penolakan akses tetap berlaku meskipun URL dimasukkan secara langsung.
