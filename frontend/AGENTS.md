# AGENTS.md — GarudaBase Frontend (Astro + Vue)

This repository is part of **GarudaBase** ([github.com/garudabase](https://github.com/garudabase)).

## Security & Architecture Rules

1. **Zero Token Exposure in Browser**: Never store JWT `access_token` or `refresh_token` in `localStorage` or `sessionStorage`. Always use the Astro Server BFF (`/api/auth/*`) with `HttpOnly`, `SameSite=Lax`, `Secure` (prod) cookies.
2. **Strict TypeScript**: `tsconfig.json` uses `astro/tsconfigs/strict`. Must pass `npm run check` (`astro check`) and `npm run build` before committing.
3. **Minimal Client JS**: Keep pages as server-rendered `.astro` components; use Vue 3 islands (`client:load` / `client:idle`) only for interactive forms and session tables.
4. **Security Headers & CSRF**: Enforce CSP, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff` in `src/middleware.ts` and `security.checkOrigin: true` in `astro.config.mjs`.
5. **i18n**: Forward `Accept-Language` (`en` / `id`) to the backend API so RFC 9457 error responses match the user's language.
