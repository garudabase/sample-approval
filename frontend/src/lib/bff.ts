import type { AstroCookies } from 'astro';
import type { Locale } from './i18n';

export const ACCESS_COOKIE = 'gb_access_token';
export const REFRESH_COOKIE = 'gb_refresh_token';

export function getBackendBaseUrl(): string {
  return process.env.BACKEND_API_URL ?? import.meta.env.BACKEND_API_URL ?? 'http://127.0.0.1:8000';
}

export function setAuthCookies(
  cookies: AstroCookies,
  accessToken: string,
  refreshToken: string,
): void {
  const isProd = import.meta.env.PROD;

  cookies.set(ACCESS_COOKIE, accessToken, {
    httpOnly: true,
    sameSite: 'lax',
    secure: isProd,
    path: '/',
    maxAge: 60 * 15,
  });

  cookies.set(REFRESH_COOKIE, refreshToken, {
    httpOnly: true,
    sameSite: 'lax',
    secure: isProd,
    path: '/',
    maxAge: 60 * 60 * 24 * 14,
  });
}

export function clearAuthCookies(cookies: AstroCookies): void {
  cookies.delete(ACCESS_COOKIE, { path: '/' });
  cookies.delete(REFRESH_COOKIE, { path: '/' });
}

export async function backendFetch(
  path: string,
  options: {
    method?: string;
    body?: unknown;
    accessToken?: string;
    locale?: Locale;
    requestId?: string;
    headers?: Record<string, string>;
  } = {},
): Promise<Response> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'Accept-Language': options.locale ?? 'en',
    ...options.headers,
  };

  if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json';
  }
  if (options.accessToken) {
    headers.Authorization = `Bearer ${options.accessToken}`;
  }
  if (options.requestId) {
    headers['X-Request-Id'] = options.requestId;
  }

  return fetch(`${getBackendBaseUrl()}${path}`, {
    method: options.method ?? 'GET',
    headers,
    body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
  });
}

export async function refreshSessionIfNeeded(
  cookies: AstroCookies,
  locale: Locale,
): Promise<string | null> {
  const refreshToken = cookies.get(REFRESH_COOKIE)?.value;
  if (!refreshToken) {
    return null;
  }

  const res = await backendFetch('/api/v1/auth/refresh', {
    method: 'POST',
    body: { refreshToken },
    locale,
  });

  if (!res.ok) {
    clearAuthCookies(cookies);
    return null;
  }

  const data = (await res.json()) as { access_token: string; refresh_token: string };
  setAuthCookies(cookies, data.access_token, data.refresh_token);

  return data.access_token;
}

export async function authenticatedProxy(
  cookies: AstroCookies,
  locale: Locale,
  path: string,
  options: { method?: string; body?: unknown; headers?: Record<string, string> } = {},
): Promise<Response> {
  let token = cookies.get(ACCESS_COOKIE)?.value ?? (await refreshSessionIfNeeded(cookies, locale));
  if (!token) {
    return new Response(JSON.stringify({ detail: 'Unauthorized' }), {
      status: 401,
      headers: { 'Content-Type': 'application/json' },
    });
  }

  let res = await backendFetch(path, {
    method: options.method ?? 'GET',
    body: options.body,
    accessToken: token,
    locale,
    headers: options.headers,
  });

  if (res.status === 401) {
    token = await refreshSessionIfNeeded(cookies, locale);
    if (!token) {
      return new Response(JSON.stringify({ detail: 'Unauthorized' }), {
        status: 401,
        headers: { 'Content-Type': 'application/json' },
      });
    }
    res = await backendFetch(path, {
      method: options.method ?? 'GET',
      body: options.body,
      accessToken: token,
      locale,
      headers: options.headers,
    });
  }

  if (res.status === 204) {
    return new Response(null, { status: 204 });
  }

  return new Response(await res.text(), {
    status: res.status,
    headers: { 'Content-Type': res.headers.get('Content-Type') ?? 'application/json' },
  });
}
