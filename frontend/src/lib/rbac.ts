export function hasPermission(user: App.Locals['user'], permission?: string): boolean {
  if (!user) {
    return false;
  }

  if (!permission) {
    return true;
  }

  if (user.roles.includes('ROLE_SUPER_ADMIN')) {
    return true;
  }

  return user.permissions.includes(permission);
}
