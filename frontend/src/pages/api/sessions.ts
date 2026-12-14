import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const GET: APIRoute = async ({ cookies, locals }) => {
  return authenticatedProxy(cookies, locals.locale, '/api/v1/sessions');
};

export const DELETE: APIRoute = async ({ request, cookies, locals }) => {
  const url = new URL(request.url);
  const id = url.searchParams.get('id');
  const path = id ? `/api/v1/sessions/${encodeURIComponent(id)}` : '/api/v1/sessions';
  return authenticatedProxy(cookies, locals.locale, path, { method: 'DELETE' });
};
