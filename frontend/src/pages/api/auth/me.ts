import type { APIRoute } from 'astro';
import { authenticatedProxy, clearAuthCookies } from '@/lib/bff';

export const PATCH: APIRoute = async ({ request, cookies, locals }) => {
  const body = await request.json().catch(() => null);
  return authenticatedProxy(cookies, locals.locale, '/api/v1/auth/me', {
    method: 'PATCH',
    body,
  });
};

export const DELETE: APIRoute = async ({ cookies, locals }) => {
  const res = await authenticatedProxy(cookies, locals.locale, '/api/v1/auth/me', {
    method: 'DELETE',
  });

  if (res.ok || res.status === 204) {
    clearAuthCookies(cookies);
  }

  return res;
};
