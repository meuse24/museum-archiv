import { expect, test, type Page } from '@playwright/test';
import { chooseOption, createCompletedExhibit, deleteCurrentExhibit, login, uniqueSuffix } from './support';

async function selectCatalog(page: Page, name: string) {
  await chooseOption(page, 'Katalog', name);
}

async function createCatalogItem(page: Page, catalog: string, code: string, name: string, parent?: { label: string; option: string }) {
  await selectCatalog(page, catalog);
  await page.getByRole('button', { name: 'Neuer Eintrag' }).click();
  const dialog = page.getByRole('dialog', { name: new RegExp(`Eintrag in .*${catalog}.* anlegen`) });
  await dialog.getByRole('textbox', { name: 'Code' }).fill(code);
  await dialog.getByRole('textbox', { name: 'Bezeichnung' }).fill(name);
  if (parent) {
    await dialog.getByRole('combobox', { name: new RegExp(`^${parent.label}`) }).click();
    await page.getByRole('option', { name: parent.option, exact: true }).click();
  }
  await dialog.getByRole('button', { name: 'Anlegen' }).click();
  await expect(page.getByText('Katalogeintrag angelegt')).toBeVisible();
  await expect(page.getByText(name, { exact: true })).toBeVisible();
}

function itemBox(page: Page, name: string) {
  return page.getByText(name, { exact: true }).locator('xpath=ancestor::div[contains(@class,"MuiBox-root")][2]');
}

test('Admin pflegt hierarchische Katalogdaten und führt referenzierte Zustände zusammen', async ({ page }) => {
  test.setTimeout(150_000);
  const suffix = uniqueSuffix();
  const standort = `[E2E] Standort ${suffix}`;
  const raum = `[E2E] Raum ${suffix}`;
  const ablage = `[E2E] Ablage ${suffix}`;
  const quelle = `[E2E] Zustand Quelle ${suffix}`;
  const ziel = `[E2E] Zustand Ziel ${suffix}`;
  const umbenannt = `${quelle} bearbeitet`;
  const title = `[PLAYWRIGHT-E2E] Katalogreferenz ${suffix}`;

  await login(page);
  await page.goto('kataloge');
  await expect(page.getByRole('heading', { name: 'Katalogverwaltung' })).toBeVisible();

  await createCatalogItem(page, 'Standorte', `e2e_standort_${suffix}`, standort);
  await createCatalogItem(page, 'Räume', `e2e_raum_${suffix}`, raum, { label: 'Standort', option: `${standort} (e2e_standort_${suffix})` });
  await createCatalogItem(page, 'Ablagen', `e2e_ablage_${suffix}`, ablage, { label: 'Raum', option: `${raum} (e2e_raum_${suffix})` });
  await createCatalogItem(page, 'Zustände', `e2e_zustand_q_${suffix}`, quelle);
  await createCatalogItem(page, 'Zustände', `e2e_zustand_z_${suffix}`, ziel);

  await itemBox(page, quelle).getByRole('button', { name: 'Bearbeiten' }).click();
  const edit = page.getByRole('dialog', { name: 'Katalogeintrag bearbeiten' });
  await edit.getByRole('textbox', { name: 'Bezeichnung' }).fill(umbenannt);
  await edit.getByRole('button', { name: 'Speichern' }).click();
  await expect(page.getByText(umbenannt, { exact: true })).toBeVisible();

  await itemBox(page, umbenannt).getByRole('button', { name: 'Stilllegen' }).click();
  await expect(itemBox(page, umbenannt).getByText('Stillgelegt')).toBeVisible();
  await itemBox(page, umbenannt).getByRole('button', { name: 'Reaktivieren' }).click();
  await expect(itemBox(page, umbenannt).getByText('Aktiv')).toBeVisible();

  const detailUrl = await createCompletedExhibit(page, { title, note: `[PLAYWRIGHT-E2E] ${suffix}`, condition: umbenannt });
  await expect(page.getByText(umbenannt, { exact: true })).toBeVisible();

  await page.goto('kataloge');
  await selectCatalog(page, 'Zustände');
  await itemBox(page, umbenannt).getByRole('button', { name: 'Zusammenführen' }).click();
  const merge = page.getByRole('dialog', { name: new RegExp('zusammenführen') });
  await merge.getByRole('combobox', { name: 'Zieleintrag' }).click();
  await page.getByRole('option', { name: `${ziel} (e2e_zustand_z_${suffix})`, exact: true }).click();
  await merge.getByRole('button', { name: 'Zusammenführen' }).click();
  await expect(page.getByText('1 Referenzen zusammengeführt')).toBeVisible();
  await expect(itemBox(page, umbenannt).getByText('Stillgelegt')).toBeVisible();

  await page.goto(detailUrl);
  await expect(page.getByText(ziel, { exact: true })).toBeVisible();
  await deleteCurrentExhibit(page);
});
