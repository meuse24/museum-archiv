import { expect, test } from '@playwright/test';
import { login } from './support';

test('Logout beendet die sichtbare und die serverseitige Sitzung', async ({ page }) => {
  await login(page);

  await page.getByRole('button', { name: 'Hauptmenü' }).click();
  await page.getByRole('menuitem', { name: 'Logout' }).click();

  await expect(page).toHaveURL(/\/archiv\/login$/);
  await expect(page.getByRole('heading', { name: 'Login' })).toBeVisible();

  const authStatus = await page.evaluate(async () => {
    const response = await fetch('/archiv/api/v1/auth/index.php?_path=me', {
      credentials: 'include',
      cache: 'no-store',
    });
    return response.status;
  });
  expect(authStatus).toBe(401);

  await page.goto('admin');
  await expect(page).toHaveURL(/\/archiv\/login$/);
});
