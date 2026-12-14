# Deploying to Shared Hosting / cPanel / Hostinger

This guide explains how to deploy `garudabase/backend-php-symfony` to Apache or LiteSpeed shared hosting (cPanel, Hostinger hPanel) safely without Docker.

---

## 1. Hosting Requirements

- **PHP 8.3 or 8.4** with extensions enabled: `sodium`, `openssl`, `intl`, `mbstring`, `ctype`, `iconv`, `fileinfo`, and `pdo_pgsql` (or `pdo_mysql` if you regenerate Doctrine migrations for MariaDB/MySQL).
- **Apache / LiteSpeed** with `mod_rewrite` enabled (supported via [public/.htaccess](../public/.htaccess)).
- **Database & Redis**:
  - **PostgreSQL 16+** & **Redis 7+**: Default Doctrine migrations target PostgreSQL (`UUID`, `JSON`). On shared hosting where only MySQL/MariaDB is provided locally, either:
    1. Connect over TLS to managed PostgreSQL (e.g., Neon, Supabase, RDS) and TLS Redis (`rediss://...`, e.g., Upstash) in `.env.local`, **or**
    2. Use a Cloud/VPS plan that supports PostgreSQL + Redis natively, **or**
    3. Switch `DATABASE_URL` to MySQL/MariaDB and regenerate `src/Migrations/` before initial migration (`doctrine:migrations:diff`).

---

## 2. Directory Layout (Never Expose `.env` Inside `public_html`)

Upload the application **outside** the web root (for example `/home/<username>/garudabase-api/`), and point your API subdomain/domain **Document Root** directly to `/home/<username>/garudabase-api/public`.

If Hostinger/cPanel forces `public_html` as the web root:

1. Place the project in `/home/<username>/garudabase-api/`.
2. Replace `public_html` (or `public_html/api`) with a symlink to `/home/<username>/garudabase-api/public`, **or** move only the contents of `public/` into `public_html` and update the `dirname(__DIR__)` path in `public_html/index.php`.

> [!CAUTION]
> Never upload `.env`, `.env.local`, `config/jwt/private.pem`, or `var/storage/` inside `public_html/`. Private JWT keys and uploaded files must remain unreadable via HTTP.

---

## 3. Environment Setup (`.env.local`)

1. Copy `.env.prod.example` to `.env.local` in `/home/<username>/garudabase-api/.env.local`.
2. Generate strong secrets locally or via SSH (`php -r 'echo bin2hex(random_bytes(32)).PHP_EOL;'` for `APP_SECRET` and `MFA_ENCRYPTION_KEY`).
3. Generate RS256 JWT keys (via SSH or upload securely generated keys with `chmod 600`):
   ```bash
   php bin/console lexik:jwt:generate-keypair --skip-if-exists
   ```
4. Configure strict production settings:
   - `APP_ENV=prod`
   - `APP_DEBUG=0`
   - `CORS_ALLOW_ORIGIN='^https://app\.yourdomain\.com$'`
   - `TRUSTED_PROXIES=127.0.0.1,REMOTE_ADDR` (or Cloudflare/reverse-proxy CIDR ranges)
   - `STORAGE_DRIVER=local` (stores in `var/storage/`; keep `var/` writable `0750` by PHP) or `STORAGE_DRIVER=s3` for R2/S3/MinIO.

---

## 4. Composer Install, Migrations & Cache Warmup

Run via SSH (or upload pre-built `vendor/` built with PHP 8.4):

```bash
composer install --no-dev --optimize-autoloader --classmap-authoritative
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console app:seed-rbac
php bin/console app:create-admin admin@yourdomain.com
php bin/console cache:clear --env=prod --no-debug
```

---

## 5. Authorization Header & Cron Jobs

- [public/.htaccess](../public/.htaccess) forwards `HTTP:Authorization` (`E=HTTP_AUTHORIZATION:%1`) so Bearer JWTs work under Apache FastCGI / LiteSpeed / cPanel.
- Set a cPanel Cron Job (daily at 02:00) to purge expired/revoked sessions:
  ```bash
  /usr/local/bin/php /home/<username>/garudabase-api/bin/console app:purge-sessions --days=30 --env=prod >/dev/null 2>&1
  ```

---

## 6. Post-Deploy Verification

Run the included smoke test against your deployed HTTPS API URL:

```bash
BASE_URL=https://api.yourdomain.com ./scripts/smoke-test.sh
```
