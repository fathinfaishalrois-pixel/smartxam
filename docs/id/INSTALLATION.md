# Panduan instalasi — Bahasa Indonesia

## 1. Persyaratan

- PHP 8.3+
- Composer 2
- SQLite dengan ekstensi `pdo_sqlite`
- Ekstensi PHP `mbstring`, `openssl`, `fileinfo`, `dom`, `xml`, dan `zip` (zip + dom diperlukan untuk DOCX)
- Node.js 22 LTS dan npm untuk membangun aset Vite
- Poppler (`pdftotext`) untuk ekstraksi teks PDF, kecuali `smalot/pdfparser` sudah tersedia melalui Composer

Pastikan perintah berikut tersedia:

```bash
php -v
composer --version
node --version
npm --version
```

Periksa ekstensi PHP:

```bash
php -m
```

Aktifkan ekstensi yang diperlukan pada `php.ini` yang digunakan CLI, lalu restart terminal/Laragon bila perlu. PHP CLI dapat memakai `php.ini` yang berbeda dari Apache.

## 2. Clone repository

Jalankan perintah berikut untuk mengunduh repository resmi AI Smart Exam:

```bash
git clone https://github.com/fathinfaishalrois-pixel/smartxam.git
cd smartxam
```

Jika repository disalin ke fork atau mirror, gunakan URL clone milik salinan tersebut.

## 3. Install dependency PHP

```bash
composer install
```

## 4. Siapkan environment

Windows PowerShell:

```powershell
Copy-Item .env.example .env
New-Item -ItemType File -Force database/database.sqlite
```

Linux/macOS:

```bash
cp .env.example .env
touch database/database.sqlite
```

Pastikan `.env` memakai SQLite:

```dotenv
APP_NAME="AI Smart Exam"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=sqlite
```

Jangan commit file `.env`.

## 5. Generate key dan migrate

```bash
php artisan key:generate
php artisan migrate
```

## 6. Build aset frontend

```bash
npm install
npm run build
```

Untuk pengembangan dengan hot reload, gunakan `npm run dev` di terminal terpisah.

## 7. Jalankan aplikasi

```bash
php artisan optimize:clear
php artisan serve
```

Buka `http://127.0.0.1:8000`. Daftar akun lokal melalui halaman register, lalu login.

## 8. Troubleshooting

- **`could not find driver`**: aktifkan `pdo_sqlite` pada PHP CLI.
- **DOCX tidak dapat dibaca**: aktifkan ekstensi `zip` dan `dom`.
- **PDF reader tidak tersedia**: instal Poppler dan pastikan `pdftotext` dapat dijalankan dari terminal, atau pasang parser PDF PHP yang kompatibel.
- **Vite manifest tidak ditemukan**: jalankan `npm install` lalu `npm run build`.
- **Permission denied**: pastikan `storage/` dan `bootstrap/cache/` dapat ditulis oleh proses PHP.
- **APP_KEY missing**: jalankan `php artisan key:generate`.
- **Migration gagal**: pastikan file `database/database.sqlite` ada dan `pdo_sqlite` aktif.

Untuk instalasi Laragon, jalankan perintah dari terminal yang menggunakan PHP 8.3+ milik Laragon.
