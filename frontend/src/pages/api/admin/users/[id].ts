import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const PATCH: APIRoute = async ({ params, request, cookies, locals }) => {
  const body = await request.json().catch(() => null);
  return authenticatedProxy(
    cookies,
    locals.locale,
    `/api/v1/admin/users/${encodeURIComponent(params.id ?? '')}`,
    { method: 'PATCH', body },
  );
};

export const DELETE: APIRoute = async ({ params, cookies, locals }) => {
  return authenticatedProxy(
    cookies,
    locals.locale,
    `/api/v1/admin/users/${encodeURIComponent(params.id ?? '')}`,
    { method: 'DELETE' },
  );
};
