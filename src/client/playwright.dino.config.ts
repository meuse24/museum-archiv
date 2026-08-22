import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './e2e',
  testMatch: 'dino-standalone.spec.ts',
  fullyParallel: false,
  workers: 1,
  timeout: 30_000,
  expect: { timeout: 5_000 },
  outputDir: 'test-results/dino',
  reporter: [
    ['list'],
    ['html', { open: 'never', outputFolder: 'playwright-report/dino' }],
  ],
  use: {
    baseURL: 'http://127.0.0.1:5180/archiv/',
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
  webServer: {
    command: 'npm run dev -- --host 127.0.0.1 --port 5180',
    url: 'http://127.0.0.1:5180/archiv/dino/index.html',
    reuseExistingServer: true,
    timeout: 30_000,
  },
  projects: [
    { name: 'chromium-desktop', use: { ...devices['Desktop Chrome'] } },
    { name: 'chromium-touch', use: { ...devices['Pixel 5'] } },
    { name: 'webkit-touch', use: { ...devices['iPhone 13'] } },
    {
      name: 'chromium-landscape',
      use: {
        ...devices['Desktop Chrome'],
        viewport: { width: 740, height: 390 },
        hasTouch: true,
        isMobile: true,
      },
    },
  ],
});
