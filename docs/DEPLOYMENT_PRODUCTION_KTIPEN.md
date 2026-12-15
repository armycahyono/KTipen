# KTipen — Production Deployment & Operations Guide

## 1. Server Requirements (Minimum Recommended Estimate)
- **OS:** Ubuntu 22.04 / 24.04 LTS (or equivalent Linux / Windows Server)
- **PHP:** `8.3+` with extensions: `pdo_mysql`, `mysqli`, `bcmath`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, `curl`
- **Database:** MySQL `8.0+` (InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`)
- **Web Server:** Nginx + PHP-FPM `8.3` (or Apache with `mod_rewrite`)
- **Build Tools:** Composer `2.x`, Node.js `20+` & npm (for frontend build only)
- **Estimated Compute:** 2 vCPU, 4 GB RAM, 40 GB SSD (sufficient for initial multi-tenant UMKM workloads; scale vertically or add dedicated MySQL host as tenant count grows)
- **Background Workers:** **Not required** at launch (POS, Inventory, Procurement, Expense, Reporting, and Provisioning run synchronously with database transactions and `OperationalLock`; no Redis or WebSocket server required).

## 2. Environment Configuration (`.env` Production Template)
Never store real credentials in Git. Configure the following in production `.env`:

```dotenv
APP_NAME=KTipen
APP_ENV=production
APP_KEY=<generated-via-php-artisan-key:generate>
APP_DEBUG=false
APP_URL=https://app.ktipen.id
APP_BASE_DOMAIN=ktipen.id
APP_TIMEZONE=Asia/Jakarta

# Platform Database (SaaS, Tenants, Plans, Subscriptions, Platform Users)
DB_PLATFORM_HOST=127.0.0.1
DB_PLATFORM_PORT=3306
DB_PLATFORM_DATABASE=ktipen_platform
DB_PLATFORM_USERNAME=<platform_db_user>
DB_PLATFORM_PASSWORD=<platform_db_password>

# Operational Database (Branches, Warehouses, Catalog, Inventory, POS, Procurement, Expense)
DB_CONNECTION=operational
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ktipen_operational
DB_USERNAME=<operational_db_user>
DB_PASSWORD=<operational_db_password>

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
CACHE_STORE=file
SANCTUM_STATEFUL_DOMAINS=app.ktipen.id,console.ktipen.id

MAIL_MAILER=smtp
MAIL_HOST=<smtp_host>
MAIL_PORT=587
MAIL_USERNAME=<smtp_user>
MAIL_PASSWORD=<smtp_password>
MAIL_FROM_ADDRESS=no-reply@ktipen.id
MAIL_FROM_NAME="KTipen"
```

## 3. Production Deployment Sequence
1. **Provision Server & MySQL:** Install PHP 8.3, MySQL 8.0, Nginx, Composer, and Node.js.
2. **Create KTipen Databases:**
   ```sql
   CREATE DATABASE ktipen_platform CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE ktipen_operational CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
3. **Configure `.env`:** Copy `.env.example` to `.env`, populate production values, and run `php artisan key:generate`.
4. **Install Backend Dependencies:** `composer install --no-dev --optimize-autoloader`
5. **Build Frontend Assets:**
   ```bash
   cd frontend && npm ci && npm run build
   ```
6. **Run Separated Migrations (NEVER mix paths):**
   ```bash
   php artisan migrate --database=platform --path=database/migrations/platform --force
   php artisan migrate --database=operational --path=database/migrations/operational --force
   ```
7. **Run Safe Production Seeders:**
   ```bash
   php artisan db:seed --class="Database\\Seeders\\PlatformSeeder" --force
   php artisan db:seed --class="Database\\Seeders\\OperationalSeeder" --force
   ```
8. **Storage & Permissions:** `php artisan storage:link` and set writable permissions on `storage/` and `bootstrap/cache/`.
9. **Web Server & TLS/HTTPS:** Point Nginx root to `/path/to/ktipen/public`, enforce HTTPS redirect (`301`), configure `TRUSTED_PROXIES` if behind a reverse proxy/load balancer.
10. **Optimize Laravel Caches:**
    ```bash
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    ```
11. **Verify Health Check & Smoke Test:** `curl -fsS https://app.ktipen.id/api/v1/health` -> expects HTTP `200` with `"status":"ok"`.

## 4. Operations, Backup & Restore
- **Daily Automated Backups (Both Databases + Storage):**
  ```bash
  mysqldump --single-transaction --routines --triggers ktipen_platform | gzip > /backups/ktipen_platform_$(date +%F).sql.gz
  mysqldump --single-transaction --routines --triggers ktipen_operational | gzip > /backups/ktipen_operational_$(date +%F).sql.gz
  tar -czf /backups/ktipen_storage_$(date +%F).tar.gz storage/app/public
  ```
- **Restore Procedure:**
  ```bash
  gunzip < /backups/ktipen_platform_YYYY-MM-DD.sql.gz | mysql ktipen_platform
  gunzip < /backups/ktipen_operational_YYYY-MM-DD.sql.gz | mysql ktipen_operational
  ```
- **Maintenance Mode & Rollback:** Use `php artisan down --retry=60` before schema upgrades and `php artisan up` after verification. Keep previous release tag + DB dump ready for rollback.
- **Log Rotation:** Configure `logrotate` on `storage/logs/laravel.log` (daily, 14–30 days retention).

## 5. Pre-Go-Live Checklist
- [ ] `APP_ENV=production` and `APP_DEBUG=false` verified
- [ ] HTTPS enforced and `SESSION_SECURE_COOKIE=true`
- [ ] `ktipen_platform` and `ktipen_operational` migrated and seeded
- [ ] Initial Platform Super Admin account created with strong password
- [ ] `GET /api/v1/health` returns `200 OK` (`platform_db: up`, `operational_db: up`)
- [ ] Backup cron + restore drill verified
- [ ] Login, Shift Open, POS Checkout, Goods Receipt, Expense, Reporting, and Logout smoke-tested
