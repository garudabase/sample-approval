import type { APIRoute } from 'astro';
import { backendFetch } from '@/lib/bff';

export const POST: APIRoute = async ({ request, locals }) => {
  const body = await request.json().catch(() => null);
  if (!body || typeof body !== 'object') {
    return new Response(JSON.stringify({ detail: 'Invalid request payload.' }), {
      status: 400,
      headers: { 'Content-Type': 'application/json' },
    });
  }

  const res = await backendFetch('/api/v1/auth/register', {
    method: 'POST',
    body,
    locale: locals.locale,
  });

  const payload = await res.text();
  return new Response(payload, {
    status: res.status,
    headers: { 'Content-Type': res.headers.get('Content-Type') ?? 'application/json' },
  });
};
