import { defineConfig, devices } from '@playwright/test';

const port = Number(process.env.E2E_PORT ?? 14321);
const liveBackendUrl = process.env.E2E_BACKEND_URL;
const mockPort = 18000;
const backendUrl = liveBackendUrl ?? `http://127.0.0.1:${mockPort}`;

export default defineConfig({
  testDir: './tests/e2e',
  fullyParallel: false,
  workers: 1,
  retries: process.env.CI ? 1 : 0,
  reporter: 'list',
  use: {
    baseURL: `http://127.0.0.1:${port}`,
    trace: 'on-first-retry',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
  webServer: [
    ...(liveBackendUrl
      ? []
      : [
          {
            command: `PORT=${mockPort} node tests/e2e/mock-backend.mjs`,
            url: `http://127.0.0.1:${mockPort}/health/ready`,
            reuseExistingServer: !process.env.CI,
            timeout: 15_000,
          },
        ]),
    {
      command: `HOST=127.0.0.1 PORT=${port} BACKEND_API_URL=${backendUrl} node dist/server/entry.mjs`,
      url: `http://127.0.0.1:${port}/api/health`,
      reuseExistingServer: !process.env.CI,
      timeout: 30_000,
    },
  ],
});
