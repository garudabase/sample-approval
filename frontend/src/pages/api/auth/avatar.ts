import type { APIRoute } from 'astro';
import { ACCESS_COOKIE, getBackendBaseUrl, refreshSessionIfNeeded } from '@/lib/bff';

export const GET: APIRoute = async ({ cookies, locals }) => {
  let token = cookies.get(ACCESS_COOKIE)?.value ?? (await refreshSessionIfNeeded(cookies, locals.locale));
  if (!token) {
    return new Response(null, { status: 401 });
  }

  let res = await fetch(`${getBackendBaseUrl()}/api/v1/auth/me/avatar`, {
    headers: { Authorization: `Bearer ${token}` },
  });

  if (res.status === 401) {
    token = await refreshSessionIfNeeded(cookies, locals.locale);
    if (!token) {
      return new Response(null, { status: 401 });
    }
    res = await fetch(`${getBackendBaseUrl()}/api/v1/auth/me/avatar`, {
      headers: { Authorization: `Bearer ${token}` },
    });
  }

  return new Response(res.body, {
    status: res.status,
    headers: {
      'Content-Type': res.headers.get('Content-Type') ?? 'application/octet-stream',
      'X-Content-Type-Options': 'nosniff',
    },
  });
};

export const POST: APIRoute = async ({ request, cookies, locals }) => {
  let token = cookies.get(ACCESS_COOKIE)?.value ?? (await refreshSessionIfNeeded(cookies, locals.locale));
  if (!token) {
    return new Response(JSON.stringify({ detail: 'Unauthorized' }), {
      status: 401,
      headers: { 'Content-Type': 'application/json' },
    });
  }

  const formData = await request.formData().catch(() => null);
  if (!formData) {
    return new Response(JSON.stringify({ detail: 'Invalid form data.' }), {
      status: 400,
      headers: { 'Content-Type': 'application/json' },
    });
  }

  const res = await fetch(`${getBackendBaseUrl()}/api/v1/auth/me/avatar`, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
      'Accept-Language': locals.locale,
    },
    body: formData,
  });

  return new Response(await res.text(), {
    status: res.status,
    headers: { 'Content-Type': res.headers.get('Content-Type') ?? 'application/json' },
  });
};
