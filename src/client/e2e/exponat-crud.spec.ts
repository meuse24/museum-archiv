import { expect, test } from '@playwright/test';
import { createCompletedExhibit, deleteCurrentExhibit, login } from './support';

test('Admin meldet sich an, legt ein vollständiges Exponat an und löscht es', async ({ page }) => {
  const marker = `[PLAYWRIGHT-E2E] ${Date.now()}`;
  const bezeichnung = `${marker} Vollständiges Exponat`;
  await login(page);
  await createCompletedExhibit(page, { title: bezeichnung, note: marker });
  await expect(page.getByText('Abgeschlossen', { exact: true })).toBeVisible();
  const detailUrl = page.url();
  await deleteCurrentExhibit(page);
  await page.goto(detailUrl);
  await expect(page.getByText('Das Exponat konnte nicht geladen werden.')).toBeVisible();
});
