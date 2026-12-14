import { describe, expect, it } from 'vitest';
import { hasPermission } from '../src/lib/rbac';

const baseUser = {
  id: '1',
  email: 'user@garudabase.dev',
  status: 'active',
  mfa_enabled: false,
  roles: ['ROLE_USER'],
  permissions: ['users:read'],
};

describe('hasPermission helper', () => {
  it('returns false for null user', () => {
    expect(hasPermission(null, 'users:read')).toBe(false);
  });

  it('allows matching permission and denies missing permission', () => {
    expect(hasPermission(baseUser, 'users:read')).toBe(true);
    expect(hasPermission(baseUser, 'audit:read')).toBe(false);
    expect(hasPermission(baseUser)).toBe(true);
  });

  it('grants all permissions to ROLE_SUPER_ADMIN', () => {
    const superAdmin = { ...baseUser, roles: ['ROLE_SUPER_ADMIN'], permissions: [] };
    expect(hasPermission(superAdmin, 'audit:read')).toBe(true);
    expect(hasPermission(superAdmin, 'roles:read')).toBe(true);
  });
});
