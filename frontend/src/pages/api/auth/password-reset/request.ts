import type { APIRoute } from 'astro';
import { backendFetch } from '@/lib/bff';

export const POST: APIRoute = async ({ request, locals }) => {
  const body = await request.json().catch(() => null);
  const res = await backendFetch('/api/v1/auth/password-reset/request', {
    method: 'POST',
    body,
    locale: locals.locale,
  });

  return new Response(await res.text(), {
    status: res.status,
    headers: { 'Content-Type': res.headers.get('Content-Type') ?? 'application/json' },
  });
};
