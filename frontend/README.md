# GarudaBase — Frontend (Astro SSR + Vue 3 + Tailwind v4 + shadcn-vue)

Enterprise-grade, security-first **Astro SSR + Vue 3 + Tailwind CSS v4 + shadcn-vue (Reka UI)** frontend template designed to pair seamlessly with any GarudaBase backend (starting with `garudabase/backend-php-symfony`).

## Features & Security Controls

- **BFF `HttpOnly` Cookie Session**: Tokens stay server-side in `HttpOnly` cookies (`/api/auth/*`) — zero JWT exposure in `localStorage`.
- **2-Step MFA & Password UX**: Conditional 6-digit TOTP challenge screen, password visibility toggle, strength meter, and MFA QR Code setup.
- **Enterprise App Shell**: Responsive sidebar + mobile drawer filtered by user permissions (`hasPermission`), Dark/Light mode toggle, and `EN`/`ID` i18n switcher.
- **Complete Security Pages**:
  - `/login`, `/forgot-password`, `/verify-email`
  - `/app` — Profile & Avatar upload (`Local` / `S3` via BFF), Change Password, MFA QR Setup, Active Sessions, and ISO 27701 Account Anonymization
  - `/app/users` — Admin User Management (`Reset MFA`, `Force Password Reset`)
  - `/app/roles` — Roles & Permissions management
  - `/app/audit-logs` — Paginated Audit Logs viewer
- **Strict Security Headers & CSRF**: `src/middleware.ts` enforces `CSP`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, and Astro's `checkOrigin: true`.
- **Production & CI**: Multi-stage `Dockerfile` (`node:24-alpine`), `/api/health` probe, Vitest unit/BFF tests (`npm test`), Playwright E2E tests (`npm run test:e2e`), `astro check`, and Trivy CVE scanning.

## Quick Start

```bash
cp .env.example .env
npm install
npm run dev

# Run checks & tests
npm run check
npm test
npm run build
npm run test:e2e
```
