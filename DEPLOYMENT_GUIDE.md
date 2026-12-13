# LIVEARENA MVP — cPanel / hPanel Shared Hosting Deployment Guide

## Requirements (Hostinger / Namecheap)
- **PHP 8.2+** (select PHP 8.2, 8.3, or 8.4 in hPanel/cPanel PHP Selector)
- **MySQL / MariaDB** database (standard shared hosting DB — zero extra monthly fees)
- **No Node.js required on the server** (all Vue 3 assets are pre-compiled locally into `public/build/`)

---

## Step 1: Build Frontend Locally
Run locally before uploading:
```bash
npm run build
```
This compiles the Vue 3 + Tailwind CSS frontend into `public/build/`.

## Step 2: Prepare Database in cPanel / hPanel
1. Create a MySQL Database and Database User, and assign **All Privileges**.
2. Note down `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`.

## Step 3: Upload Project Files
Upload the project files (excluding `node_modules/` and `.git/`) to your hosting account.
- **Recommended (Best Security):** Place Laravel root in a folder outside `public_html` (e.g., `/home/username/livearena`), and copy the contents of `public/` into `public_html/` (updating `public_html/index.php` paths to point to `../livearena/vendor/autoload.php` and `../livearena/bootstrap/app.php`), **OR** set your domain's Document Root directly to `/livearena/public` in Hostinger/cPanel!

## Step 4: Configure `.env` on Server
```env
APP_NAME=LIVEARENA
APP_ENV=production
APP_KEY=base64:...
APP_DEBUG=false
APP_URL=https://yourdomain.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_cpanel_db
DB_USERNAME=your_cpanel_user
DB_PASSWORD=your_cpanel_password

SESSION_DRIVER=file
QUEUE_CONNECTION=sync
CACHE_STORE=file
```

## Step 5: Run Migrations & Seed Admin Account
Via SSH (or cPanel Terminal):
```bash
php artisan migrate --force
php artisan db:seed --force
php artisan config:cache
php artisan route:cache
```

## Default Admin Login (Change Immediately in Admin Panel → Security)
- **URL:** `https://yourdomain.com/admin/login`
- **Email:** `admin@livearena.gg`
- **Password:** `LiveArena@2026`

## File Permissions
Ensure `storage/`, `bootstrap/cache/`, and `public/uploads/` are writable (`755`).
No `php artisan storage:link` symlink is needed because uploaded avatars and tournament banners are stored directly in `public/uploads/`.
