import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const GET: APIRoute = async ({ cookies, locals }) => {
  return authenticatedProxy(cookies, locals.locale, '/api/v1/roles');
};

export const POST: APIRoute = async ({ request, cookies, locals }) => {
  const body = await request.json().catch(() => null);
  return authenticatedProxy(cookies, locals.locale, '/api/v1/roles', {
    method: 'POST',
    body,
  });
};
