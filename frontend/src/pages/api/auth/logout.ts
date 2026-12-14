import type { APIRoute } from 'astro';
import { ACCESS_COOKIE, backendFetch, clearAuthCookies } from '@/lib/bff';

export const POST: APIRoute = async ({ cookies, locals }) => {
  const accessToken = cookies.get(ACCESS_COOKIE)?.value;
  if (accessToken) {
    await backendFetch('/api/v1/auth/logout', {
      method: 'POST',
      accessToken,
      locale: locals.locale,
    }).catch(() => null);
  }

  clearAuthCookies(cookies);

  return new Response(null, { status: 204 });
};
