import { expect, test } from '@playwright/test';
import { createCompletedExhibit, deleteCurrentExhibit, login, uniqueSuffix } from './support';

test('Ein bestehendes Exponat wird geladen, bearbeitet und erneut abgeschlossen', async ({ page }) => {
  const suffix = uniqueSuffix();
  const originalTitle = `[PLAYWRIGHT-E2E] Original ${suffix}`;
  const updatedTitle = `[PLAYWRIGHT-E2E] Bearbeitet ${suffix}`;
  const originalNote = `[PLAYWRIGHT-E2E] Ausgangsnotiz ${suffix}`;
  const updatedNote = `[PLAYWRIGHT-E2E] Aktualisierte Notiz ${suffix}`;
  const updatedPublicText = `Öffentliche Änderung ${suffix}`;

  await login(page);
  await createCompletedExhibit(page, { title: originalTitle, note: originalNote });

  await page.getByRole('link', { name: 'Bearbeiten' }).click();
  await expect(page.getByRole('heading', { name: 'Exponat bearbeiten' })).toBeVisible();
  await expect(page.getByText(/Detaildaten und Grunddaten ändern/)).toBeVisible();
  await expect(page.getByRole('combobox', { name: /^Zuordnung/ })).toHaveCount(0);

  await page.getByRole('button', { name: 'Weiter' }).click();
  await expect(page.getByRole('textbox', { name: /^Bezeichnung/ })).toHaveValue(originalTitle);
  await expect(page.getByRole('textbox', { name: /^Interne Anmerkung/ })).toHaveValue(originalNote);

  await page.getByRole('textbox', { name: /^Bezeichnung/ }).fill(updatedTitle);
  await page.getByRole('textbox', { name: /^Interne Anmerkung/ }).fill(updatedNote);
  await page.getByRole('textbox', { name: /^Beschreibung \(Text Besucherseite\)/ }).fill(updatedPublicText);
  await page.getByRole('checkbox', { name: 'Versichert' }).check();
  await page.getByRole('button', { name: 'Speichern & abschließen' }).click();

  await expect(page.getByText(/wurde als abgeschlossen gespeichert/)).toBeVisible();
  await page.getByRole('link', { name: 'Zur Detailansicht' }).click();
  await expect(page.getByRole('heading', { name: updatedTitle })).toBeVisible();
  await expect(page.getByText(updatedNote, { exact: true })).toBeVisible();
  await expect(page.getByText(updatedPublicText, { exact: true })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'ja', exact: true })).toBeVisible();
  await expect(page.getByText(originalTitle, { exact: true })).toHaveCount(0);

  await deleteCurrentExhibit(page);
});
