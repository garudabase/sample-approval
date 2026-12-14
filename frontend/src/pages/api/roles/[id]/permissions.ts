import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const PUT: APIRoute = async ({ params, request, cookies, locals }) => {
  const body = await request.json().catch(() => null);
  return authenticatedProxy(
    cookies,
    locals.locale,
    `/api/v1/roles/${encodeURIComponent(params.id ?? '')}/permissions`,
    {
      method: 'PUT',
      body,
    },
  );
};
