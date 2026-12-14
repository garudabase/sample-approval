import type { APIRoute } from 'astro';
import { ACCESS_COOKIE, authenticatedProxy, getBackendBaseUrl, refreshSessionIfNeeded } from '@/lib/bff';

export const GET: APIRoute = async ({ params, cookies, locals }) => {
  const id = params.id ?? '';
  const attachmentId = params.attachmentId ?? '';
  let token = cookies.get(ACCESS_COOKIE)?.value ?? (await refreshSessionIfNeeded(cookies, locals.locale));
  if (!token) {
    return new Response(null, { status: 401 });
  }

  const target = `${getBackendBaseUrl()}/api/v1/approvals/${encodeURIComponent(id)}/attachments/${encodeURIComponent(attachmentId)}`;
  let res = await fetch(target, {
    headers: { Authorization: `Bearer ${token}` },
  });

  if (res.status === 401) {
    token = await refreshSessionIfNeeded(cookies, locals.locale);
    if (!token) {
      return new Response(null, { status: 401 });
    }
    res = await fetch(target, {
      headers: { Authorization: `Bearer ${token}` },
    });
  }

  const headers: Record<string, string> = {
    'Content-Type': res.headers.get('Content-Type') ?? 'application/octet-stream',
    'X-Content-Type-Options': 'nosniff',
  };
  const disposition = res.headers.get('Content-Disposition');
  if (disposition) {
    headers['Content-Disposition'] = disposition;
  }

  return new Response(res.body, {
    status: res.status,
    headers,
  });
};

export const DELETE: APIRoute = async ({ params, cookies, locals }) => {
  const id = params.id ?? '';
  const attachmentId = params.attachmentId ?? '';
  return authenticatedProxy(
    cookies,
    locals.locale,
    `/api/v1/approvals/${encodeURIComponent(id)}/attachments/${encodeURIComponent(attachmentId)}`,
    { method: 'DELETE' },
  );
};
