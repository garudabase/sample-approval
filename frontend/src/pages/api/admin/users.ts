import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const GET: APIRoute = async ({ request, cookies, locals }) => {
  const url = new URL(request.url);
  const page = url.searchParams.get('page') ?? '1';
  const perPage = url.searchParams.get('per_page') ?? '20';
  return authenticatedProxy(
    cookies,
    locals.locale,
    `/api/v1/admin/users?page=${encodeURIComponent(page)}&per_page=${encodeURIComponent(perPage)}`,
  );
};

export const POST: APIRoute = async ({ request, cookies, locals }) => {
  const body = await request.json().catch(() => null);
  return authenticatedProxy(cookies, locals.locale, '/api/v1/admin/users', {
    method: 'POST',
    body,
  });
};
