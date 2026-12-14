# GarudaBase — Backend PHP (Symfony)

Enterprise-grade, security-first **PHP 8.4 + Symfony 8.2** starter template implementing GarudaBase's 5 core foundational modules, OWASP ASVS L2+ controls, ISO 27001/27701 guardrails, OpenAPI documentation, i18n (`en`/`id`), and Local/S3 file storage.

---

## Core Modules Implemented

1. **Auth & Admin** (`src/Module/Auth`) — Argon2id hashing, Login/Register/Logout, Email Verification, Password Reset, Profile Update (`PATCH /api/v1/auth/me`), Change Password, Secure Avatar Upload (`POST/GET /api/v1/auth/me/avatar`), MFA (TOTP encrypted at rest via `SecretBox` XChaCha20-Poly1305 with pending Redis verification), Brute-force lockout, Account Anonymization (`DELETE /api/v1/auth/me`), and Admin User Management (`/api/v1/admin/users`, Reset MFA & Force Password Reset).
2. **Role & Permission** (`src/Module/AccessControl`) — Granular `resource:action` RBAC + `PermissionVoter`, `app:seed-rbac`, and `app:create-admin`.
3. **Session** (`src/Module/Session`) — PostgreSQL + Redis hybrid store, Refresh token rotation + reuse detection, active session listing & revocation, `app:purge-sessions` retention command.
4. **Middleware** (`src/Module/Middleware`) — `X-Request-Id`, `Accept-Language` (`en`/`id`), Security Headers (CSP, HSTS, X-Frame-Options), CORS (`nelmio/cors-bundle`), Rate Limiting, JWT revocation check, RFC 9457 `application/problem+json` with `error_code`, and `ProdSecretGuardSubscriber`.
5. **Logs, Storage & Observability** (`src/Module/AuditLog`, `src/Core/Storage`, `src/Core/Observability`) — Structured JSON logs (`app`, `security`, `audit`) with PII redaction, paginated `audit_logs`, Flysystem storage (`STORAGE_DRIVER=local|s3`), and optional Sentry/GlitchTip integration (`SENTRY_DSN`).

---

## Quick Start (Development)

```bash
# 1. Start PostgreSQL 16, Redis 7, and Mailpit (Web UI: http://localhost:8025)
docker compose up -d

# 2. Generate JWT keys, run migrations, seed RBAC & create Super Admin
make console CMD="lexik:jwt:generate-keypair --skip-if-exists"
make console CMD="doctrine:migrations:migrate --no-interaction"
make console CMD="app:seed-rbac"
make console CMD="app:create-admin admin@garudabase.dev"

# 3. Run quality gates & tests
make cs-check
make phpstan
make test
```

## File Storage (`local` vs `s3`)
Set `STORAGE_DRIVER=local` (stores in `var/storage/`, default) or `STORAGE_DRIVER=s3` with `S3_ENDPOINT`, `S3_REGION`, `S3_BUCKET`, `S3_KEY`, `S3_SECRET`, and `S3_USE_PATH_STYLE` in `.env` / `.env.local`.

## API Documentation & LLM Discovery
- **Swagger UI** (`dev`/`test` only): `/api/doc`
- **OpenAPI 3 JSON**: `/api/doc.json`
- **LLM Guide**: `/llms.txt`

## Production Deployment
- **FrankenPHP / Docker**: Copy `.env.prod.example` to `.env.local` (or inject via Secrets Manager / Kubernetes) and run:
  ```bash
  docker compose -f compose.yaml -f compose.prod.yaml up -d --build
  ```
- **Shared Hosting / cPanel / Hostinger**: See [docs/DEPLOYMENT_CPANEL.md](docs/DEPLOYMENT_CPANEL.md) (`public/.htaccess` with `Authorization` header passthrough is included).

## Smoke Testing (Live `curl`)
```bash
./scripts/smoke-test.sh
```

See [garudabase/garudabase](https://github.com/garudabase/garudabase) for full architecture and security specifications.
