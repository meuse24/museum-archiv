import { expect, test } from '@playwright/test';
import { authStatus, chooseOption, login, uniqueSuffix } from './support';

test('Admin lädt einen Erfasser ein und die Rollenbegrenzung greift', async ({ browser, page }) => {
  const suffix = uniqueSuffix();
  const username = `playwright_e2e_user_${suffix}`;
  const displayName = `[E2E] Erfasser ${suffix}`;
  const password = `Playwright-${suffix}-9!`;

  await login(page);
  await page.goto('admin/benutzer');
  await page.getByRole('button', { name: 'Benutzer anlegen' }).click();
  const create = page.getByRole('dialog', { name: 'Neuer Benutzer' });
  await create.getByRole('textbox', { name: 'Anzeigename' }).fill(displayName);
  await create.getByRole('textbox', { name: 'Benutzername' }).fill(username);
  await create.getByRole('textbox', { name: 'E-Mail-Adresse' }).fill(`${username}@example.invalid`);
  await chooseOption(page, 'Rolle', 'Erfasser');
  await create.getByRole('button', { name: 'Speichern' }).click();
  await expect(page.getByText(username, { exact: false })).toBeVisible();

  await page.getByRole('button', { name: `Aktionen für ${displayName}` }).click();
  await page.getByRole('menuitem', { name: 'Einladungslink anzeigen' }).click();
  const invitationDialog = page.getByRole('dialog', { name: 'Einmaliger Einladungslink' });
  const rawInvitation = await invitationDialog.locator('textarea, input').first().inputValue();
  const generated = new URL(rawInvitation);
  const appOrigin = new URL(page.url()).origin;
  const invitationUrl = `${appOrigin}${generated.pathname}${generated.search}${generated.hash}`;

  const userContext = await browser.newContext();
  const userPage = await userContext.newPage();
  await userPage.goto(invitationUrl);
  await expect(userPage.getByRole('heading', { name: 'Konto einrichten' })).toBeVisible();
  await userPage.getByLabel('Neues Passwort').fill(password);
  await userPage.getByLabel('Passwort wiederholen').fill(password);
  await userPage.getByRole('button', { name: 'Passwort speichern' }).click();
  await expect(userPage.getByText(/Passwort wurde gespeichert/)).toBeVisible();
  await login(userPage, username, password);

  const logStatus = await userPage.evaluate(async () => {
    const response = await fetch('/archiv/api/v1/admin/index.php?_path=logs', { credentials: 'include' });
    return response.status;
  });
  expect(logStatus).toBe(403);

  await expect(userPage.getByRole('link', { name: 'Administration' })).toHaveCount(0);
  await expect(userPage.getByRole('link', { name: 'Kataloge' })).toHaveCount(0);
  await userPage.goto(`${appOrigin}/archiv/admin`);
  await expect(userPage.getByText('Nur für Admins sichtbar.')).toBeVisible();

  await invitationDialog.getByRole('button', { name: 'Schließen' }).click();
  await page.getByRole('button', { name: `Aktionen für ${displayName}` }).click();
  await page.getByRole('menuitem', { name: 'Bearbeiten' }).click();
  const edit = page.getByRole('dialog', { name: /Benutzer bearbeiten/ });
  await chooseOption(page, 'Status', 'Inaktiv');
  await edit.getByRole('button', { name: 'Speichern' }).click();
  await expect(page.getByText('Benutzer aktualisiert')).toBeVisible();

  expect(await authStatus(userPage)).toBe(401);
  await userPage.reload();
  await expect(userPage).toHaveURL(/\/archiv\/login$/);
  await userContext.close();

  await page.getByRole('button', { name: `Aktionen für ${displayName}` }).click();
  await page.getByRole('menuitem', { name: 'Löschen' }).click();
  const remove = page.getByRole('dialog', { name: 'Benutzer löschen?' });
  await remove.getByRole('button', { name: 'Löschen' }).click();
  await expect(page.getByText('Benutzer gelöscht')).toBeVisible();
});
