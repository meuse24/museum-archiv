import { expect, test } from '@playwright/test';
import { authStatus, login } from './support';

test('Logout beendet die sichtbare und die serverseitige Sitzung', async ({ page }) => {
  await login(page);

  await page.getByRole('button', { name: 'Hauptmenü' }).click();
  await page.getByRole('menuitem', { name: 'Logout' }).click();

  await expect(page).toHaveURL(/\/archiv\/login$/);
  await expect(page.getByRole('heading', { name: 'Login' })).toBeVisible();

  expect(await authStatus(page)).toBe(401);

  await page.goto('admin');
  await expect(page).toHaveURL(/\/archiv\/login$/);
});
