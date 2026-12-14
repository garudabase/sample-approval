# GarudaBase Sample #2 — 3-Stage Approval Workflow System

Enterprise B2B **3-Stage Approval Workflow System** (`Requester → Reviewer → Approver`) enforcing strict **Maker–Checker Segregation of Duties (SoD)** built on **GarudaBase**:
- **Backend (`backend/`)**: PHP 8.4 + Symfony 8.2, PostgreSQL 16, Redis 7
- **Frontend (`frontend/`)**: Astro SSR + Vue 3 + Tailwind CSS (Merah-Gold-Putih theme + Zero-Trust BFF `HttpOnly` cookies)

## 3-Stage Maker–Checker Rules

1. **Stage 1 — Requester (`Maker`)**: Creates (`draft`), edits, and submits (`submitted`) or resubmits (`revision_requested` → `submitted`).
2. **Stage 2 — Reviewer (`Checker` / `ROLE_REVIEWER`)**: Reviews (`in_review`), requests revision (`revision_requested`), rejects (`rejected`), or forwards to final approval (`pending_approval`). *SoD rule: `reviewer_id !== requester_id`.*
3. **Stage 3 — Approver (`ROLE_APPROVER`)**: Issues final decision (`approved` or `rejected`). *SoD rule: `approver_id !== requester_id && approver_id !== reviewer_id`.*

## Quick Start

```bash
docker compose up -d database redis
cd backend
composer install
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console app:seed-rbac
php bin/console app:seed-approval
php bin/console app:create-admin admin@garudabase.dev --password 'ChangeMe123!'
```
