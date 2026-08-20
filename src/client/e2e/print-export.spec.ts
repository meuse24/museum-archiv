import { readFile } from 'node:fs/promises';
import { expect, test } from '@playwright/test';
import { createCompletedExhibit, deleteCurrentExhibit, login, uniqueSuffix } from './support';

test('Einzelblatt, gefilterte Druckliste und CSV enthalten das Exponat', async ({ page }) => {
  const suffix = uniqueSuffix();
  const title = `[PLAYWRIGHT-E2E] Export ${suffix}`;
  const note = `[PLAYWRIGHT-E2E] Exportnotiz ${suffix}`;

  await login(page);
  const detailUrl = await createCompletedExhibit(page, { title, note, insured: true });

  const [detailPrint] = await Promise.all([
    page.waitForEvent('popup'),
    page.getByRole('link', { name: 'Druckblatt' }).click(),
  ]);
  await detailPrint.waitForLoadState('domcontentloaded');
  await expect(detailPrint.getByRole('heading', { name: title })).toBeVisible();
  await expect(detailPrint.getByText(note, { exact: true })).toBeVisible();
  await expect(detailPrint.getByRole('button', { name: 'Drucken' })).toBeVisible();
  await detailPrint.close();

  await page.goto('exponate');
  await page.getByRole('textbox', { name: 'Volltextsuche' }).fill(suffix);
  await expect(page.getByRole('link', { name: title })).toBeVisible();

  const [listPrint] = await Promise.all([
    page.waitForEvent('popup'),
    page.getByRole('link', { name: 'Druckliste' }).click(),
  ]);
  await listPrint.waitForLoadState('domcontentloaded');
  await expect(listPrint.getByRole('heading', { name: 'Exponatliste' })).toBeVisible();
  await expect(listPrint.getByText(title, { exact: true })).toBeVisible();
  await listPrint.close();

  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('link', { name: 'CSV-Export' }).click(),
  ]);
  expect(download.suggestedFilename()).toMatch(/^exponate-\d{8}-\d{6}\.csv$/);
  const downloadPath = await download.path();
  expect(downloadPath).not.toBeNull();
  const csv = await readFile(downloadPath!, 'utf8');
  expect(csv).toContain('\uFEFFObjektnummer;Bezeichnung;Gruppe;Detailtyp');
  expect(csv).toContain(title);
  expect(csv).toContain(note);

  await page.goto(detailUrl);
  await deleteCurrentExhibit(page);
});
