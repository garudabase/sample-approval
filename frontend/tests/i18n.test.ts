import { describe, expect, it } from 'vitest';
import { resolveLocale, t } from '../src/lib/i18n';

describe('i18n helper', () => {
  it('prefers explicit cookie locale over Accept-Language header', () => {
    expect(resolveLocale('en-US,en;q=0.9', 'id')).toBe('id');
    expect(resolveLocale('id-ID,id;q=0.9', 'en')).toBe('en');
  });

  it('falls back to Accept-Language and defaults to en', () => {
    expect(resolveLocale('id-ID,id;q=0.9')).toBe('id');
    expect(resolveLocale('fr-FR,fr;q=0.9')).toBe('en');
    expect(resolveLocale(null)).toBe('en');
  });

  it('returns localized labels for en and id', () => {
    expect(t('en').signIn).toBe('Sign In');
    expect(t('id').signIn).toBe('Masuk');
  });
});
