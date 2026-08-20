import { expect, test, type Page } from '@playwright/test';

async function chooseOption(page: Page, label: string, option: string) {
  await page.getByRole('combobox', { name: new RegExp(`^${label}(?: \\*)?$`) }).click();
  await page.getByRole('option', { name: option, exact: true }).click();
}

test('Admin meldet sich an, legt ein vollständiges Exponat an und löscht es', async ({ page }) => {
  const username = process.env.MUSEUM_E2E_USERNAME;
  const password = process.env.MUSEUM_E2E_PASSWORD;
  if (!username || !password) {
    throw new Error('Die E2E-Zugangsdaten aus dem globalen Setup fehlen.');
  }

  const marker = `[PLAYWRIGHT-E2E] ${Date.now()}`;
  const bezeichnung = `${marker} Vollständiges Exponat`;

  await page.goto('login');
  await page.getByRole('textbox', { name: 'Benutzer' }).fill(username);
  await page.getByRole('textbox', { name: 'Passwort' }).fill(password);
  await page.getByRole('button', { name: 'Login' }).click();
  await expect(page).toHaveURL(/\/archiv\/exponate(?:\?.*)?$/);
  await expect(page.getByRole('heading', { name: 'Exponate' })).toBeVisible();

  await page.getByRole('link', { name: 'Neues Exponat' }).click();
  await expect(page.getByRole('heading', { name: 'Exponat erfassen' })).toBeVisible();

  await chooseOption(page, 'Zuordnung', 'Sonstiges');
  await expect(page.getByText('Detailtyp automatisch: Sonstiges')).toBeVisible();
  await page.getByRole('button', { name: 'Entwurf anlegen und weiter' }).click();
  await expect(page.getByText(/EXP-\d{4}-\d+ · Sonstiges/)).toBeVisible();
  await page.getByRole('button', { name: 'Weiter' }).click();

  await chooseOption(page, 'Epochen', '1945–2005 › 1970er Jahre');
  await page.keyboard.press('Escape');
  await chooseOption(page, 'Standort', 'Bregenz LPD');
  await chooseOption(page, 'Raum', 'Depot');
  await chooseOption(page, 'Ablage', 'Kasten/Vitrine');
  await page.getByRole('textbox', { name: 'Fach/Schublade' }).fill('E2E');
  await chooseOption(page, 'Herkunft', 'Schenkung');
  await chooseOption(page, 'Zustand', 'I');
  await page.getByRole('textbox', { name: /^Interne Anmerkung/ }).fill(marker);
  await page.getByRole('textbox', { name: /^Bezeichnung/ }).fill(bezeichnung);
  await page.getByRole('button', { name: 'Speichern & abschließen' }).click();

  await expect(page.getByText(/wurde als abgeschlossen gespeichert/)).toBeVisible();
  await page.getByRole('link', { name: 'Zur Detailansicht' }).click();
  await expect(page.getByRole('heading', { name: bezeichnung })).toBeVisible();
  await expect(page.getByText('Abgeschlossen', { exact: true })).toBeVisible();
  const detailUrl = page.url();

  await page.getByRole('button', { name: 'Löschen', exact: true }).click();
  const dialog = page.getByRole('dialog', { name: 'Exponat löschen?' });
  await expect(dialog).toBeVisible();
  await dialog.getByRole('button', { name: 'Löschen', exact: true }).click();

  await expect(page).toHaveURL(/\/archiv\/exponate(?:\?.*)?$/);
  await expect(page.getByText('Exponat gelöscht')).toBeVisible();
  await page.goto(detailUrl);
  await expect(page.getByText('Das Exponat konnte nicht geladen werden.')).toBeVisible();
});
