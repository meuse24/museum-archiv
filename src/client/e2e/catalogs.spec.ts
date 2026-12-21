import { expect, test, type Page } from '@playwright/test';
import { chooseOption, createCompletedExhibit, deleteCurrentExhibit, login, uniqueSuffix } from './support';

async function selectCatalog(page: Page, name: string) {
  await chooseOption(page, 'Katalog', name);
}

async function createCatalogItem(page: Page, catalog: string, name: string, parent?: { label: string; option: string }) {
  await selectCatalog(page, catalog);
  await page.getByRole('button', { name: 'Neuer Eintrag' }).click();
  const dialog = page.getByRole('dialog', { name: new RegExp(`Eintrag in .*${catalog}.* anlegen`) });
  await expect(dialog.getByRole('textbox', { name: 'Code' })).toHaveCount(0);
  await dialog.getByRole('textbox', { name: 'Bezeichnung' }).fill(name);
  if (parent) {
    await dialog.getByRole('combobox', { name: new RegExp(`^${parent.label}`) }).click();
    await page.getByRole('option', { name: parent.option }).click();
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

  await createCatalogItem(page, 'Standorte', standort);
  await createCatalogItem(page, 'Räume', raum, { label: 'Standort', option: standort });
  await createCatalogItem(page, 'Ablagen', ablage, { label: 'Raum', option: raum });
  await createCatalogItem(page, 'Zustände', quelle);
  await createCatalogItem(page, 'Zustände', ziel);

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
  await page.getByRole('option', { name: ziel }).click();
  await merge.getByRole('button', { name: 'Zusammenführen' }).click();
  await expect(page.getByText('1 Referenzen zusammengeführt')).toBeVisible();
  await expect(itemBox(page, umbenannt).getByText('Stillgelegt')).toBeVisible();

  await page.goto(detailUrl);
  await expect(page.getByText(ziel, { exact: true })).toBeVisible();
  await deleteCurrentExhibit(page);
});

test('Admin ergänzt Standort, Raum und Ablage direkt beim Bearbeiten', async ({ page }) => {
  test.setTimeout(150_000);
  const suffix = uniqueSuffix();
  const title = `[PLAYWRIGHT-E2E] Standortwahl ${suffix}`;
  await login(page);
  const detailUrl = await createCompletedExhibit(page, { title, note: title });
  await page.getByRole('link', { name: 'Bearbeiten' }).click();
  await page.getByRole('button', { name: 'Weiter', exact: true }).click();
  for (const label of ['Standort', 'Raum', 'Ablage']) {
    const name = `[E2E] ${label} ${suffix}`;
    await page.getByRole('button', { name: `${label} anlegen` }).click();
    const dialog = page.getByRole('dialog');
    if (label !== 'Standort') await expect(dialog).toContainText(`${label === 'Raum' ? 'Standort' : 'Raum'} ${suffix}`);
    await dialog.getByRole('textbox', { name: /^Bezeichnung/ }).fill(name);
    await dialog.getByRole('button', { name: 'Anlegen und übernehmen' }).click();
    await expect(page.getByRole('combobox', { name: new RegExp(`^${label}`) })).toHaveText(name);
  }
  await expect(page.getByRole('textbox', { name: 'Fach/Schublade' })).toHaveValue('E2E');
  await expect(page.getByRole('textbox', { name: /^Bezeichnung/ })).toHaveValue(title);
  await page.getByRole('button', { name: 'Speichern & abschließen' }).click();
  await expect(page.getByText(/wurde als abgeschlossen gespeichert/)).toBeVisible();
  await page.goto(detailUrl);
  await expect(page.getByText(`Ablage ${suffix}`, { exact: false })).toBeVisible();
  await page.getByRole('link', { name: 'Bewertungen' }).click();
  await page.getByLabel(/Betrag in Euro/).fill('37');
  await page.getByRole('button', { name: 'Schätzer anlegen' }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('textbox').fill(`[E2E] Gutachter ${suffix}`);
  await dialog.getByRole('button', { name: 'Anlegen und übernehmen' }).click();
  await expect(page.getByRole('combobox', { name: /^Schätzer/ })).toHaveText(`[E2E] Gutachter ${suffix}`);
  await expect(page.getByLabel(/Betrag in Euro/)).toHaveValue('37');
  await page.goto(detailUrl);
  await deleteCurrentExhibit(page);
});

test('Schnellanlage behält Mehrfachauswahl und berücksichtigt Taschenart und Unterepochen', async ({ page }) => {
  test.setTimeout(120_000);
  const suffix = uniqueSuffix();
  await login(page);
  await page.goto('exponate/neu');
  await chooseOption(page, 'Zuordnung', 'Ausrüstung');
  await page.getByRole('button', { name: 'Entwurf anlegen und weiter' }).click();
  await chooseOption(page, 'Ausrüstungsarten', 'Beleuchtung');
  await page.keyboard.press('Escape');
  const dialog = page.getByRole('dialog');
  const add = async (label: string) => {
    await page.getByRole('button', { name: `${label} anlegen`, exact: true }).click();
    await dialog.getByRole('textbox').fill(`[E2E] ${label} ${suffix}`);
  };
  const submit = dialog.getByRole('button', { name: 'Anlegen und übernehmen' });
  await add('Ausrüstungsart');
  await dialog.getByRole('checkbox', { name: 'Taschenart erforderlich' }).check();
  await submit.click();
  const selected = page.getByRole('combobox', { name: /^Ausrüstungsarten/ });
  await expect(selected).toContainText('Beleuchtung');
  await expect(selected).toContainText(suffix);
  await expect(page.getByRole('button', { name: 'Weiter', exact: true })).toBeDisabled();
  await add('Taschenart');
  await submit.click();
  await page.getByRole('button', { name: 'Weiter', exact: true }).click();
  await chooseOption(page, 'Epochen', '1938–1945');
  await page.keyboard.press('Escape');
  await add('Epoche');
  await chooseOption(page, 'Übergeordnete Epoche', '1945–2005');
  await submit.click();
  const epochs = page.getByRole('combobox', { name: /^Epochen/ });
  await expect(epochs).toContainText('1938–1945');
  await expect(epochs).toContainText(`1945–2005 › [E2E] Epoche ${suffix}`);
  await add('Herkunftsart');
  await dialog.getByRole('textbox').fill(' schenkung ');
  await dialog.getByRole('button', { name: 'Vorhandenen übernehmen' }).click();
  await expect(page.getByRole('combobox', { name: /^Herkunft/ })).toHaveText('Schenkung');
  await add('Zustandsanmerkung');
  await submit.click();
  await expect(page.getByRole('combobox', { name: /^Zustandsanmerkungen/ })).toContainText(suffix);
});

test('Neue Uniformart übernimmt den Detailtyp und lässt Dienstgrade unverändert', async ({ page }) => {
  await login(page);
  await page.goto('exponate/neu');
  await chooseOption(page, 'Zuordnung', 'Uniformierung');
  await chooseOption(page, 'Detailtyp', 'Kopfbedeckung');
  await page.getByRole('button', { name: 'Entwurf anlegen und weiter' }).click();
  await page.getByRole('button', { name: 'Art anlegen' }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toContainText('Detailtyp · Kopfbedeckung');
  const name = `[E2E] Kappe ${uniqueSuffix()}`;
  await dialog.getByRole('textbox').fill(name);
  await dialog.getByRole('button', { name: 'Anlegen und übernehmen' }).click();
  await expect(page.getByRole('combobox', { name: /^Art/ })).toHaveText(name);
  await expect(page.getByRole('button', { name: /^(Dienstgrad|Verwendungsgruppe) anlegen/ })).toHaveCount(0);
});
