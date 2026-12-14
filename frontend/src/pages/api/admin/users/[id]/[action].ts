import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const POST: APIRoute = async ({ params, cookies, locals }) => {
  const { id, action } = params;
  if (!id || (action !== 'reset-mfa' && action !== 'force-password-reset')) {
    return new Response(JSON.stringify({ detail: 'Invalid admin action.' }), {
      status: 400,
      headers: { 'Content-Type': 'application/json' },
    });
  }

  return authenticatedProxy(
    cookies,
    locals.locale,
    `/api/v1/admin/users/${encodeURIComponent(id)}/${action}`,
    { method: 'POST' },
  );
};
