import type { APIRoute } from 'astro';
import { backendFetch, setAuthCookies } from '@/lib/bff';

export const POST: APIRoute = async ({ request, cookies, locals }) => {
  const body = await request.json().catch(() => null);
  if (!body || typeof body !== 'object') {
    return new Response(JSON.stringify({ detail: 'Invalid request payload.' }), {
      status: 400,
      headers: { 'Content-Type': 'application/json' },
    });
  }

  const res = await backendFetch('/api/v1/auth/login', {
    method: 'POST',
    body,
    locale: locals.locale,
  });

  const payload = (await res.json().catch(() => ({}))) as Record<string, unknown>;
  if (!res.ok) {
    return new Response(JSON.stringify(payload), {
      status: res.status,
      headers: { 'Content-Type': 'application/problem+json' },
    });
  }

  if (typeof payload.access_token === 'string' && typeof payload.refresh_token === 'string') {
    setAuthCookies(cookies, payload.access_token, payload.refresh_token);
  }

  return new Response(
    JSON.stringify({
      authenticated: true,
      session_id: payload.session_id ?? null,
    }),
    {
      status: 200,
      headers: { 'Content-Type': 'application/json' },
    },
  );
};
