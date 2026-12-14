import { afterEach, describe, expect, it, vi } from 'vitest';
import type { AstroCookies } from 'astro';
import {
  ACCESS_COOKIE,
  REFRESH_COOKIE,
  authenticatedProxy,
  clearAuthCookies,
  setAuthCookies,
} from '../src/lib/bff';

function createMockCookies(initial: Record<string, string> = {}) {
  const store = new Map<string, string>(Object.entries(initial));
  const setCalls: Array<{ name: string; value: string; options: Record<string, unknown> }> = [];
  const deleteCalls: string[] = [];

  const cookies = {
    get: (name: string) => {
      const value = store.get(name);
      return value !== undefined ? { value } : undefined;
    },
    set: (name: string, value: string, options: Record<string, unknown> = {}) => {
      store.set(name, value);
      setCalls.push({ name, value, options });
    },
    delete: (name: string) => {
      store.delete(name);
      deleteCalls.push(name);
    },
  } as unknown as AstroCookies;

  return { cookies, store, setCalls, deleteCalls };
}

describe('BFF cookie and authenticatedProxy flow', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('sets HttpOnly SameSite=Lax auth cookies and clears them', () => {
    const { cookies, store, setCalls, deleteCalls } = createMockCookies();

    setAuthCookies(cookies, 'acc-1', 'ref-1');
    expect(store.get(ACCESS_COOKIE)).toBe('acc-1');
    expect(store.get(REFRESH_COOKIE)).toBe('ref-1');
    expect(setCalls.every((c) => c.options.httpOnly === true && c.options.sameSite === 'lax')).toBe(true);

    clearAuthCookies(cookies);
    expect(deleteCalls).toEqual([ACCESS_COOKIE, REFRESH_COOKIE]);
    expect(store.size).toBe(0);
  });

  it('returns 401 without calling backend when no auth cookies exist', async () => {
    const fetchSpy = vi.spyOn(globalThis, 'fetch');
    const { cookies } = createMockCookies();

    const res = await authenticatedProxy(cookies, 'en', '/api/v1/auth/me');
    expect(res.status).toBe(401);
    expect(fetchSpy).not.toHaveBeenCalled();
  });

  it('refreshes token on 401 and retries the request with the new access token', async () => {
    const { cookies, store } = createMockCookies({
      [ACCESS_COOKIE]: 'expired-access',
      [REFRESH_COOKIE]: 'valid-refresh',
    });

    const fetchSpy = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(new Response(JSON.stringify({ detail: 'Expired' }), { status: 401 }))
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({ access_token: 'fresh-access', refresh_token: 'fresh-refresh' }),
          { status: 200 },
        ),
      )
      .mockResolvedValueOnce(new Response(JSON.stringify({ email: 'user@garudabase.dev' }), { status: 200 }));

    const res = await authenticatedProxy(cookies, 'id', '/api/v1/auth/me');

    expect(res.status).toBe(200);
    expect(fetchSpy).toHaveBeenCalledTimes(3);
    expect(store.get(ACCESS_COOKIE)).toBe('fresh-access');
    expect(store.get(REFRESH_COOKIE)).toBe('fresh-refresh');
  });

  it('clears cookies when refresh token is rejected', async () => {
    const { cookies, store } = createMockCookies({
      [ACCESS_COOKIE]: 'expired-access',
      [REFRESH_COOKIE]: 'revoked-refresh',
    });

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(new Response(JSON.stringify({ detail: 'Expired' }), { status: 401 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ detail: 'Revoked' }), { status: 401 }));

    const res = await authenticatedProxy(cookies, 'en', '/api/v1/auth/me');
    expect(res.status).toBe(401);
    expect(store.size).toBe(0);
  });
});
