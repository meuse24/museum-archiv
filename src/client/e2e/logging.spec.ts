import { expect, test } from '@playwright/test';
import { login } from './support';

test('Admin sieht nur das bereinigte Betriebsprotokoll', async ({ page }) => {
  await login(page);
  await page.goto('admin#betriebsprotokoll');
  await expect(page.getByRole('heading', { name: 'Betriebsprotokoll' })).toBeVisible();
  await expect(page.getByText(/Logging ist (deaktiviert|aktiv|konfiguriert)/)).toBeVisible();

  const response = await page.request.get('/archiv/api/v1/admin/index.php?_path=logs');
  expect(response.status()).toBe(200);
  expect(response.headers()['cache-control']).toContain('no-store');
  const payload = await response.json() as { events: unknown[] };
  expect(payload.events.length).toBeLessThanOrEqual(100);
  const serialized = JSON.stringify(payload);
  expect(serialized).not.toMatch(/"(?:trace|message|file|sql)"\s*:/i);
});
