import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const POST: APIRoute = async ({ params, request, cookies, locals }) => {
  const id = encodeURIComponent(params.id ?? '');
  const attachmentId = encodeURIComponent(params.attachmentId ?? '');
  const body = await request.json().catch(() => ({}));

  return authenticatedProxy(
    cookies,
    locals.locale,
    `/api/v1/approvals/${id}/attachments/${attachmentId}/comments`,
    { method: 'POST', body },
  );
};
