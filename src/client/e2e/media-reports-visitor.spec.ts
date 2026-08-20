import { expect, test } from '@playwright/test';
import { createCompletedExhibit, deleteCurrentExhibit, login, uniqueSuffix } from './support';

const onePixelPng = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
  'base64',
);

test('Exponat verbindet Suche, Beilage, Besucherseite, Bewertung und Versicherungsreport', async ({ browser, page }) => {
  const suffix = uniqueSuffix();
  const title = `[PLAYWRIGHT-E2E] Museumsstück ${suffix}`;
  const internalNote = `[PLAYWRIGHT-E2E] intern ${suffix}`;
  const publicText = `Öffentliche E2E-Besonderheit ${suffix}`;
  const imageName = `e2e-titelbild-${suffix}.png`;
  const caption = `E2E Titelbild ${suffix}`;

  await login(page);
  const detailUrl = await createCompletedExhibit(page, {
    title,
    note: internalNote,
    publicText,
    insured: true,
  });
  const exhibitId = Number(new URL(detailUrl).pathname.match(/\/exponate\/(\d+)/)?.[1]);
  expect(exhibitId).toBeGreaterThan(0);

  await page.goto('exponate');
  await page.getByRole('textbox', { name: 'Volltextsuche' }).fill(suffix);
  await expect(page.getByRole('link', { name: title })).toBeVisible();

  await page.goto(`exponate/${exhibitId}/beilagen`);
  await page.locator('input[type="file"]').setInputFiles({ name: imageName, mimeType: 'image/png', buffer: onePixelPng });
  await expect(page.getByText('Beilage hochgeladen')).toBeVisible();
  await expect(page.getByText(imageName, { exact: true })).toBeVisible();
  await page.getByRole('textbox', { name: 'Beschriftung' }).fill(caption);
  await page.getByRole('textbox', { name: 'Urheber' }).fill('Playwright');
  // Der Checkbox-Klick speichert sofort und laedt den kontrollierten Wert
  // erneut. click() wartet hier nicht auf einen rein lokalen Zwischenzustand.
  await page.getByRole('checkbox', { name: 'Titelbild' }).click();
  await expect(page.getByText('Beilage aktualisiert')).toBeVisible();
  await expect(page.getByRole('checkbox', { name: 'Titelbild' })).toBeChecked();
  await page.getByRole('button', { name: 'Metadaten speichern' }).click();
  await expect(page.getByText('Beilage aktualisiert')).toBeVisible();
  await page.locator('input[type="file"]').setInputFiles({ name: imageName, mimeType: 'image/png', buffer: onePixelPng });
  await expect(page.getByText('Diese Datei wurde bereits hochgeladen.')).toBeVisible();
  await page.reload();
  await expect(page.getByRole('textbox', { name: 'Beschriftung' })).toHaveValue(caption);
  await expect(page.getByRole('textbox', { name: 'Urheber' })).toHaveValue('Playwright');
  await expect(page.getByRole('checkbox', { name: 'Titelbild' })).toBeChecked();

  await page.goto(`exponate/${exhibitId}/werte`);
  await page.getByRole('textbox', { name: 'Betrag in Euro' }).fill('1234.56');
  await page.getByRole('textbox', { name: 'Anmerkung' }).fill(`E2E Bewertung ${suffix}`);
  await page.getByRole('button', { name: 'Bewertung hinzufügen' }).click();
  await expect(page.getByText('Bewertung erfasst')).toBeVisible();
  await expect(page.getByText('aktuell')).toBeVisible();
  await expect(page.getByText(/€\s*1\.234,56/)).toBeVisible();

  await page.goto(`exponate/${exhibitId}`);
  const visitorHref = await page.getByRole('link', { name: 'Besucherseite' }).getAttribute('href');
  expect(visitorHref).toBeTruthy();
  const visitorContext = await browser.newContext();
  const visitorPage = await visitorContext.newPage();
  await visitorPage.goto(new URL(visitorHref!, page.url()).toString());
  await expect(visitorPage.getByRole('heading', { name: title })).toBeVisible();
  await expect(visitorPage.getByText(publicText)).toBeVisible();
  await expect(visitorPage.getByText(internalNote)).toHaveCount(0);
  await expect(visitorPage.getByRole('img', { name: title })).toBeVisible();
  await visitorContext.close();

  await page.goto('berichte/versicherung');
  await page.getByRole('checkbox', { name: 'Nur versicherte Exponate' }).check();
  await expect(page.getByText(/€\s*1\.234,56/).first()).toBeVisible();

  await page.goto(detailUrl);
  await deleteCurrentExhibit(page);
});
