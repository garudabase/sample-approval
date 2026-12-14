import { expect, test } from '@playwright/test';

test.describe('GarudaBase BFF Auth, 2-Step MFA & RBAC E2E', () => {
  test('health endpoint returns ok and protected routes redirect unauthenticated users', async ({ page, request }) => {
    const health = await request.get('/api/health');
    expect(health.status()).toBe(200);
    expect(await health.json()).toEqual({ status: 'ok' });

    for (const protectedPath of ['/app', '/app/users', '/app/roles', '/app/audit-logs']) {
      await page.goto(protectedPath);
      await expect(page).toHaveURL(/\/login$/);
    }
  });

  test('supports theme toggle, registration, 2-step MFA admin login, profile update, and logout', async ({ page }) => {
    await page.goto('/login');

    // Theme toggle switches dark class on <html>
    const initialDark = await page.evaluate(() => document.documentElement.classList.contains('dark'));
    await page.locator('#theme-toggle').click();
    const afterToggleDark = await page.evaluate(() => document.documentElement.classList.contains('dark'));
    expect(afterToggleDark).toBe(!initialDark);

    // Registration UI + password strength indicator
    await page.getByRole('button', { name: 'Create Account' }).click();
    await expect(page.getByRole('heading', { name: 'Create Account' })).toBeVisible();
    await page.locator('input[type="email"]').fill('newuser@garudabase.dev');
    await page.locator('input[autocomplete="current-password"]').fill('StrongPass123!@#');
    await expect(page.getByText('4/4')).toBeVisible();
    await page.getByRole('button', { name: 'Create Account' }).click();
    await expect(page.getByText('Account created.')).toBeVisible();

    // Admin login step 1: triggers 6-digit MFA challenge
    await page.locator('input[type="email"]').fill('admin@garudabase.dev');
    await page.locator('input[autocomplete="current-password"]').fill('AdminStrong123!');
    await page.getByRole('button', { name: 'Sign In' }).click();

    await expect(page.getByPlaceholder('123456')).toBeVisible();

    // Admin login step 2: submit valid MFA code -> redirects to /app
    await page.getByPlaceholder('123456').fill('123456');
    await page.getByRole('button', { name: 'Verify & Sign In' }).click();
    await expect(page).toHaveURL(/\/app$/);
    await expect(page.getByText('GarudaBase Zero-Trust BFF Workspace')).toBeVisible();

    // Sidebar displays permission-gated admin links
    const nav = page.locator('aside nav');
    await expect(nav.getByRole('link', { name: 'Users' })).toBeVisible();
    await expect(nav.getByRole('link', { name: 'Roles & Permissions' })).toBeVisible();
    await expect(nav.getByRole('link', { name: 'Audit Logs' })).toBeVisible();

    // Navigate to /app/profile and update profile full name
    await nav.getByRole('link', { name: 'Profile' }).click();
    await expect(page).toHaveURL(/\/app\/profile$/);
    const fullNameInput = page.locator('input[placeholder="Supardi"]');
    await fullNameInput.fill('Garuda Admin Updated');
    await page.getByRole('button', { name: 'Save Profile' }).click();
    await expect(page.getByText('Profile updated successfully.')).toBeVisible();

    // Upload 1x1 PNG avatar via UI
    const png1x1 = Buffer.from(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
      'base64',
    );
    await page.locator('input[type="file"]').setInputFiles({
      name: 'avatar.png',
      mimeType: 'image/png',
      buffer: png1x1,
    });
    await page.getByRole('button', { name: 'Upload Avatar' }).click();
    await expect(page.getByText('Avatar updated successfully.')).toBeVisible();
    await expect(page.getByAltText('Profile Avatar')).toBeVisible();

    // Navigate to /app/users
    await nav.getByRole('link', { name: 'Users' }).click();
    await expect(page).toHaveURL(/\/app\/users$/);
    await expect(page.getByText('member@garudabase.dev')).toBeVisible();

    // Sign out from /app/profile
    await nav.getByRole('link', { name: 'Profile' }).click();
    await expect(page).toHaveURL(/\/app\/profile$/);
    await page.getByRole('button', { name: 'Sign Out' }).click();
    await expect(page).toHaveURL(/\/login$/);
  });

  test('hides admin sidebar links and blocks /app/users for regular ROLE_USER', async ({ page }) => {
    await page.goto('/login');
    await page.locator('input[type="email"]').fill('member@garudabase.dev');
    await page.locator('input[autocomplete="current-password"]').fill('MemberStrong123!');
    await page.getByRole('button', { name: 'Sign In' }).click();

    await expect(page).toHaveURL(/\/app$/);
    const nav = page.locator('aside nav');
    await expect(nav.getByRole('link', { name: 'Dashboard' })).toBeVisible();
    await expect(nav.getByRole('link', { name: 'Users' })).toHaveCount(0);
    await expect(nav.getByRole('link', { name: 'Roles & Permissions' })).toHaveCount(0);
    await expect(nav.getByRole('link', { name: 'Audit Logs' })).toHaveCount(0);

    // Direct navigation to admin routes redirects back to /app
    for (const adminRoute of ['/app/users', '/app/roles', '/app/audit-logs']) {
      await page.goto(adminRoute);
      await expect(page).toHaveURL(/\/app$/);
    }
  });
});
