import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const PATCH: APIRoute = async ({ params, cookies, locals }) => {
  const id = encodeURIComponent(params.id ?? '');
  const attachmentId = encodeURIComponent(params.attachmentId ?? '');
  const commentId = encodeURIComponent(params.commentId ?? '');

  return authenticatedProxy(
    cookies,
    locals.locale,
    `/api/v1/approvals/${id}/attachments/${attachmentId}/comments/${commentId}/resolve`,
    { method: 'PATCH' },
  );
};
