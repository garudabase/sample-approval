import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const POST: APIRoute = async ({ cookies, locals }) => {
  return authenticatedProxy(cookies, locals.locale, '/api/v1/auth/mfa/setup', {
    method: 'POST',
  });
};
