import { defineMiddleware } from 'astro:middleware';
import { ACCESS_COOKIE, backendFetch, clearAuthCookies, refreshSessionIfNeeded } from './lib/bff';
import { resolveLocale } from './lib/i18n';

export const onRequest = defineMiddleware(async (context, next) => {
  const locale = resolveLocale(
    context.request.headers.get('accept-language'),
    context.cookies.get('gb_locale')?.value,
  );
  context.locals.locale = locale;
  context.locals.user = null;

  const { pathname } = context.url;

  if (pathname.startsWith('/app')) {
    let accessToken = context.cookies.get(ACCESS_COOKIE)?.value ?? null;

    if (!accessToken) {
      accessToken = await refreshSessionIfNeeded(context.cookies, locale);
    }

    if (!accessToken) {
      return context.redirect('/login');
    }

    let meRes = await backendFetch('/api/v1/auth/me', { accessToken, locale });
    if (meRes.status === 401) {
      const refreshed = await refreshSessionIfNeeded(context.cookies, locale);
      if (!refreshed) {
        return context.redirect('/login');
      }
      meRes = await backendFetch('/api/v1/auth/me', { accessToken: refreshed, locale });
    }

    if (!meRes.ok) {
      clearAuthCookies(context.cookies);
      return context.redirect('/login');
    }

    context.locals.user = (await meRes.json()) as App.Locals['user'];
  }

  const response = await next();

  const isAttachmentStream = pathname.startsWith('/api/approvals/') && pathname.includes('/attachments/');

  response.headers.set('X-Content-Type-Options', 'nosniff');
  response.headers.set('X-Frame-Options', isAttachmentStream ? 'SAMEORIGIN' : 'DENY');
  response.headers.set('Referrer-Policy', 'strict-origin-when-cross-origin');
  response.headers.set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');
  response.headers.set(
    'Content-Security-Policy',
    `default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; frame-src 'self' blob:; frame-ancestors ${isAttachmentStream ? "'self'" : "'none'"}`,
  );

  return response;
});
