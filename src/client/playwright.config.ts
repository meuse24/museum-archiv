import { defineConfig, devices } from '@playwright/test';

const fixtureIsManagedExternally = process.env.MUSEUM_E2E_MANAGED === '1';

export default defineConfig({
  testDir: './e2e',
  fullyParallel: false,
  workers: 1,
  timeout: 60_000,
  expect: { timeout: 10_000 },
  globalSetup: fixtureIsManagedExternally ? undefined : './e2e/global-setup.ts',
  globalTeardown: fixtureIsManagedExternally ? undefined : './e2e/global-teardown.ts',
  reporter: [
    ['list'],
    ['html', { open: 'never', outputFolder: 'playwright-report' }],
  ],
  use: {
    baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://localhost:5175/archiv/',
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
});
