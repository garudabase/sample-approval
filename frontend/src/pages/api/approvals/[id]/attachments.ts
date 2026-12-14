import type { APIRoute } from 'astro';
import { ACCESS_COOKIE, getBackendBaseUrl, refreshSessionIfNeeded } from '@/lib/bff';

export const POST: APIRoute = async ({ params, request, cookies, locals }) => {
  const id = params.id ?? '';
  let token = cookies.get(ACCESS_COOKIE)?.value ?? (await refreshSessionIfNeeded(cookies, locals.locale));
  if (!token) {
    return new Response(JSON.stringify({ detail: 'Unauthorized' }), {
      status: 401,
      headers: { 'Content-Type': 'application/json' },
    });
  }

  const formData = await request.formData().catch(() => null);
  if (!formData) {
    return new Response(JSON.stringify({ detail: 'Invalid form data.' }), {
      status: 400,
      headers: { 'Content-Type': 'application/json' },
    });
  }

  const target = `${getBackendBaseUrl()}/api/v1/approvals/${encodeURIComponent(id)}/attachments`;
  let res = await fetch(target, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${token}`,
      'Accept-Language': locals.locale,
    },
    body: formData,
  });

  if (res.status === 401) {
    token = await refreshSessionIfNeeded(cookies, locals.locale);
    if (token) {
      res = await fetch(target, {
        method: 'POST',
        headers: {
          Authorization: `Bearer ${token}`,
          'Accept-Language': locals.locale,
        },
        body: formData,
      });
    }
  }

  return new Response(await res.text(), {
    status: res.status,
    headers: { 'Content-Type': res.headers.get('Content-Type') ?? 'application/json' },
  });
};
