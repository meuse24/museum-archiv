import { expect, type Page } from '@playwright/test';

export function e2eCredentials() {
  const username = process.env.MUSEUM_E2E_USERNAME;
  const password = process.env.MUSEUM_E2E_PASSWORD;
  if (!username || !password) throw new Error('Die E2E-Zugangsdaten aus dem globalen Setup fehlen.');
  return { username, password };
}

export function uniqueSuffix() {
  return `${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;
}

export async function chooseOption(page: Page, label: string, option: string | RegExp) {
  // MUI haengt bei Select-Feldern den aktuell gewaehlten Wert an den
  // Accessible Name (z. B. "Katalog Standorte"). Textfelder tun das nicht.
  await page.getByRole('combobox', { name: new RegExp(`^${label}(?: \\*| .*)?$`) }).click();
  await page.getByRole('option', { name: option, exact: typeof option === 'string' }).click();
}

export async function login(page: Page, username?: string, password?: string) {
  const fixture = e2eCredentials();
  await page.goto('login');
  await page.getByRole('textbox', { name: 'Benutzer' }).fill(username ?? fixture.username);
  await page.getByRole('textbox', { name: 'Passwort' }).fill(password ?? fixture.password);
  await page.getByRole('button', { name: 'Login' }).click();
  await expect(page).toHaveURL(/\/archiv\/exponate(?:\?.*)?$/);
  await expect(page.getByRole('heading', { name: 'Exponate' })).toBeVisible();
}

export async function authStatus(page: Page) {
  return page.evaluate(async () => {
    const response = await fetch('/archiv/api/v1/auth/index.php?_path=me', {
      credentials: 'include',
      cache: 'no-store',
    });
    return response.status;
  });
}

export async function searchExhibit(page: Page, query: string, title: string) {
  await page.goto('exponate');
  await page.getByRole('textbox', { name: 'Volltextsuche' }).fill(query);
  await expect(page.getByRole('link', { name: title })).toBeVisible();
}

export async function openLinkPopup(page: Page, linkName: string) {
  const [popup] = await Promise.all([
    page.waitForEvent('popup'),
    page.getByRole('link', { name: linkName }).click(),
  ]);
  await popup.waitForLoadState('domcontentloaded');
  return popup;
}

export async function createCompletedExhibit(page: Page, values: {
  title: string;
  note: string;
  publicText?: string;
  insured?: boolean;
  condition?: string;
}) {
  await page.goto('exponate/neu');
  await chooseOption(page, 'Zuordnung', 'Sonstiges');
  await expect(page.getByText('Detailtyp automatisch: Sonstiges')).toBeVisible();
  await page.getByRole('button', { name: 'Entwurf anlegen und weiter' }).click();
  await page.getByRole('button', { name: 'Weiter' }).click();
  await chooseOption(page, 'Epochen', '1945–2005 › 1970er Jahre');
  await page.keyboard.press('Escape');
  await chooseOption(page, 'Standort', 'Bregenz LPD');
  await chooseOption(page, 'Raum', 'Depot');
  await chooseOption(page, 'Ablage', 'Kasten/Vitrine');
  await page.getByRole('textbox', { name: 'Fach/Schublade' }).fill('E2E');
  await chooseOption(page, 'Herkunft', 'Schenkung');
  await chooseOption(page, 'Zustand', values.condition ?? 'I');
  await page.getByRole('textbox', { name: /^Interne Anmerkung/ }).fill(values.note);
  await page.getByRole('textbox', { name: /^Bezeichnung/ }).fill(values.title);
  if (values.publicText) {
    await page.getByRole('textbox', { name: /^Beschreibung \(Text Besucherseite\)/ }).fill(values.publicText);
  }
  if (values.insured) await page.getByRole('checkbox', { name: 'Versichert' }).check();
  await page.getByRole('button', { name: 'Speichern & abschließen' }).click();
  await expect(page.getByText(/wurde als abgeschlossen gespeichert/)).toBeVisible();
  await page.getByRole('link', { name: 'Zur Detailansicht' }).click();
  await expect(page.getByRole('heading', { name: values.title })).toBeVisible();
  return page.url();
}

export async function deleteCurrentExhibit(page: Page) {
  await page.getByRole('button', { name: 'Löschen', exact: true }).click();
  const dialog = page.getByRole('dialog', { name: 'Exponat löschen?' });
  await dialog.getByRole('button', { name: 'Löschen', exact: true }).click();
  await expect(page).toHaveURL(/\/archiv\/exponate(?:\?.*)?$/);
  await expect(page.getByText('Exponat gelöscht')).toBeVisible();
}
