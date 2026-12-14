import type { APIRoute } from 'astro';

export const POST: APIRoute = async ({ request, cookies }) => {
  const body = (await request.json().catch(() => null)) as { locale?: string } | null;
  const locale = body?.locale === 'id' ? 'id' : 'en';

  cookies.set('gb_locale', locale, {
    httpOnly: false,
    sameSite: 'lax',
    path: '/',
    maxAge: 60 * 60 * 24 * 365,
  });

  return new Response(JSON.stringify({ locale }), {
    status: 200,
    headers: { 'Content-Type': 'application/json' },
  });
};
