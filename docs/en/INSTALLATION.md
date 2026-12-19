# Installation guide — English

## 1. Requirements

- PHP 8.3+
- Composer 2
- SQLite with the `pdo_sqlite` extension
- PHP extensions `mbstring`, `openssl`, `fileinfo`, `dom`, `xml`, and `zip` (zip + dom are required for DOCX)
- Node.js 22 LTS and npm to build Vite assets
- Poppler (`pdftotext`) for PDF text extraction, unless `smalot/pdfparser` is available through Composer

Check your tools:

```bash
php -v
composer --version
node --version
npm --version
php -m
```

Enable required extensions in the `php.ini` used by the CLI. PHP CLI may use a different `php.ini` from Apache.

## 2. Clone the repository

Replace the URL with the actual GitHub repository URL:

```bash
git clone https://github.com/fathinfaishalrois-pixel/smartxam.git
cd smartxam
```

## 3. Install PHP dependencies

```bash
composer install
```

## 4. Configure the environment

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

Make sure `.env` uses SQLite:

```dotenv
APP_NAME="AI Smart Exam"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=sqlite
```

Never commit `.env`.

## 5. Generate the application key and migrate

```bash
php artisan key:generate
php artisan migrate
```

## 6. Build frontend assets

```bash
npm install
npm run build
```

For hot reload during development, run `npm run dev` in a separate terminal.

## 7. Start the application

```bash
php artisan optimize:clear
php artisan serve
```

Open `http://127.0.0.1:8000`. Register a local account and sign in.

## 8. Troubleshooting

- **`could not find driver`**: enable `pdo_sqlite` for PHP CLI.
- **DOCX cannot be read**: enable PHP `zip` and `dom`.
- **No PDF reader available**: install Poppler and make sure `pdftotext` is available in the terminal, or install a compatible PHP PDF parser.
- **Vite manifest missing**: run `npm install` and `npm run build`.
- **Permission denied**: ensure `storage/` and `bootstrap/cache/` are writable by PHP.
- **APP_KEY missing**: run `php artisan key:generate`.
- **Migration fails**: verify that `database/database.sqlite` exists and `pdo_sqlite` is enabled.

For Laragon, run commands in a terminal using Laragon's PHP 8.3+ installation.
