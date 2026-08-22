import { expect, test, type Page } from '@playwright/test';

function isExpectedGuestAuthUrl(rawUrl: string) {
  const url = new URL(rawUrl);
  return url.pathname === '/archiv/api/auth/me'
    || url.pathname === '/api/auth/me'
    || ((url.pathname === '/archiv/api/v1/auth/index.php' || url.pathname === '/api/v1/auth/index.php')
      && url.searchParams.get('_path') === 'me');
}

function installDiagnostics(page: Page) {
  const problems: string[] = [];
  page.on('console', (message) => {
    if (message.type() !== 'error') return;
    const expectedGuestAuth = message.text().includes('401 (Unauthorized)')
      && isExpectedGuestAuthUrl(message.location().url);
    if (!expectedGuestAuth) problems.push(message.text());
  });
  page.on('pageerror', (error) => problems.push(error.message));
  page.on('requestfailed', (request) => problems.push(`requestfailed ${request.url()}`));
  page.on('response', (response) => {
    if (response.status() < 400) return;
    const url = new URL(response.url());
    const expectedGuestAuth = response.status() === 401 && isExpectedGuestAuthUrl(response.url());
    if (!expectedGuestAuth) problems.push(`${response.status()} ${url.pathname}`);
  });
  return problems;
}

const HIGHSCORE_ENDPOINT = '**/api/v1/pausengame/index.php*';

/**
 * Haelt den gemeinsamen Bestwert fuer einen Test auf einem festen Wert. Ohne
 * das haengt jede Erwartung an der Anzeige am tatsaechlichen Serverbestand,
 * den frueher gelaufene Tests bereits erhoeht haben koennen.
 */
async function pinSharedHighScore(page: Page, highScore: number) {
  await page.route(HIGHSCORE_ENDPOINT, (route) => route.fulfill({
    status: 200,
    contentType: 'application/json; charset=utf-8',
    body: JSON.stringify({ high_score: highScore, updated_at: highScore > 0 ? '2026-08-22T12:00:00+00:00' : null }),
  }));
}

test('bindet das öffentliche Spiel ohne Fokusdiebstahl ein und wird bereit', async ({ page }) => {
  const problems = installDiagnostics(page);
  await page.goto('pausengame');

  const frame = page.locator('iframe[title="Dino-Pausengame"]');
  // Die Build-Kennung an der URL verhindert, dass ein Browser mit warmem
  // Cache das Spieldokument eines frueheren Deployments wiederverwendet.
  await expect(frame).toHaveAttribute('src', /\/archiv\/dino\/index\.html\?v=[a-z0-9]+$/);
  await expect(frame).toHaveAttribute('allow', 'fullscreen');
  await expect(page.getByRole('button', { name: 'Spiel starten' })).toBeEnabled();
  await page.waitForTimeout(200);
  expect(await page.evaluate(() => document.activeElement?.tagName)).not.toBe('IFRAME');

  const stageHeight = await page.getByTestId('dino-stage').evaluate((element) => element.getBoundingClientRect().height);
  expect(stageHeight).toBeGreaterThanOrEqual(220);
  expect(stageHeight).toBeLessThanOrEqual(320);
  expect(problems).toEqual([]);
});

test('wiederholt den Ready-Handshake nach einer cachebedingt verlorenen ersten Anfrage', async ({ page }) => {
  await page.route('**/dino/index.html*', (route) => route.fulfill({
    status: 200,
    contentType: 'text/html; charset=utf-8',
    body: `<!doctype html><html lang="de"><body><script>
      setTimeout(() => {
        window.addEventListener('message', (event) => {
          if (event.origin !== location.origin || event.source !== window.parent) return;
          if (event.data?.source !== 'museum-archiv-dino'
            || event.data?.version !== 1
            || event.data?.type !== 'DINO_REQUEST_READY') return;
          window.parent.postMessage({
            source: 'museum-archiv-dino',
            version: 1,
            type: 'DINO_READY',
            payload: { muted: false, highScore: 0 }
          }, location.origin);
        });
      }, 750);
    </script></body></html>`,
  }));

  await page.goto('pausengame');
  await expect(page.getByRole('button', { name: 'Spiel starten' })).toBeEnabled();
  await expect(page.getByRole('alert')).toHaveCount(0);
});

test('steuert Fokus, Pause, Sound, Neustart und bestätigten Highscore-Reset', async ({ page }) => {
  const pageErrors: string[] = [];
  page.on('pageerror', (error) => pageErrors.push(error.message));
  await pinSharedHighScore(page, 0);
  await page.goto('pausengame');
  await expect(page.getByRole('button', { name: 'Spiel starten' })).toBeEnabled();
  const game = page.frameLocator('iframe[title="Dino-Pausengame"]');

  await page.getByRole('button', { name: 'Spiel starten' }).click();
  await expect(game.locator('.runner-container')).toBeFocused();
  await page.keyboard.press('Space');
  await expect.poll(() => game.locator('body').evaluate(() => JSON.parse(window.render_game_to_text()).mode)).toBe('running');

  await page.getByRole('button', { name: 'Pause' }).click();
  await expect(page.getByRole('button', { name: 'Fortsetzen' })).toBeVisible();
  await expect.poll(() => game.locator('body').evaluate(() => JSON.parse(window.render_game_to_text()).mode)).toBe('paused');
  await page.getByRole('button', { name: 'Fortsetzen' }).click();
  await expect.poll(() => game.locator('body').evaluate(() => JSON.parse(window.render_game_to_text()).mode)).toBe('running');

  await page.getByRole('button', { name: 'Sound aus' }).click();
  await expect(page.getByRole('button', { name: 'Sound an' })).toBeVisible();
  await expect.poll(() => game.locator('body').evaluate(() => JSON.parse(window.render_game_to_text()).muted)).toBe(true);

  await expect.poll(() => game.locator('body').evaluate(() => JSON.parse(window.render_game_to_text()).mode), {
    timeout: 10_000,
  }).toBe('crashed');
  const crashedScore = await game.locator('body').evaluate(() => JSON.parse(window.render_game_to_text()).score as number);
  expect(crashedScore).toBeGreaterThan(0);
  await page.getByRole('button', { name: 'Neustart' }).click();
  expect(pageErrors).toEqual([]);
  await expect.poll(() => game.locator('body').evaluate(() => JSON.parse(window.render_game_to_text()).mode)).toBe('running');
  expect(await game.locator('body').evaluate(() => JSON.parse(window.render_game_to_text()).score as number)).toBeLessThan(crashedScore);

  await page.getByRole('button', { name: 'Highscore löschen' }).click();
  await expect(page.getByRole('dialog')).toContainText('lokal in diesem Browser');
  await page.getByRole('button', { name: 'Löschen' }).click();
  await expect(page.getByText(/Highscore: 0/)).toBeVisible();
});

test('wertet einen direkten Klick in die Spielfläche als explizite Aktivierung', async ({ page }) => {
  await page.goto('pausengame');
  await expect(page.getByTestId('dino-stage')).toHaveAttribute('data-frame-state', 'ready');
  const game = page.frameLocator('iframe[title="Dino-Pausengame"]');
  await game.locator('canvas').click({ position: { x: 80, y: 100 } });
  await expect(page.getByTestId('dino-stage')).toHaveAttribute('data-frame-state', 'active');
});

test('nimmt Klicks auf der Karte neben dem Spielfeld an', async ({ page }) => {
  await pinSharedHighScore(page, 0);
  await page.goto('pausengame');
  await expect(page.getByTestId('dino-stage')).toHaveAttribute('data-frame-state', 'ready');

  const stage = page.getByTestId('dino-stage');
  const stageBox = await stage.boundingBox();
  const canvasBox = await page.frameLocator('iframe[title="Dino-Pausengame"]').locator('canvas').boundingBox();
  expect(stageBox).not.toBeNull();
  expect(canvasBox).not.toBeNull();

  // Linker Rand der Karte, deutlich neben dem Spielfeld: Von hier aus laesst
  // sich spielen, ohne mit Zeiger oder Finger die Sicht zu verstellen.
  const x = stageBox!.x + Math.max(8, (canvasBox!.x - stageBox!.x) / 2);
  const y = stageBox!.y + stageBox!.height / 2;
  expect(x).toBeLessThan(canvasBox!.x);

  await page.mouse.click(x, y);
  await expect(page.getByTestId('dino-stage')).toHaveAttribute('data-frame-state', 'active');
  await expect.poll(() => page.frameLocator('iframe[title="Dino-Pausengame"]').locator('body')
    .evaluate(() => JSON.parse(window.render_game_to_text()).mode)).toBe('running');
});

test('ignoriert fremde, unbekannte und um Zusatzfelder erweiterte Nachrichten', async ({ page }) => {
  await page.goto('pausengame');
  await expect(page.getByRole('button', { name: 'Spiel starten' })).toBeEnabled();
  const game = page.frameLocator('iframe[title="Dino-Pausengame"]');

  await game.locator('body').evaluate(() => {
    parent.postMessage({
      source: 'museum-archiv-dino',
      version: 1,
      type: 'DINO_ERROR',
      payload: { code: 'INIT_FAILED', message: 'darf nicht erscheinen' },
      extra: true,
    }, location.origin);
    parent.postMessage({
      source: 'museum-archiv-dino',
      version: 99,
      type: 'DINO_ERROR',
      payload: { code: 'INIT_FAILED', message: 'falsche Version' },
    }, location.origin);
  });

  await page.waitForTimeout(100);
  await expect(page.getByText('darf nicht erscheinen')).toHaveCount(0);
  await expect(page.getByText('falsche Version')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Spiel starten' })).toBeEnabled();

  const initialMuted = await game.locator('body').evaluate(() => JSON.parse(window.render_game_to_text()).muted);
  await page.locator('iframe[title="Dino-Pausengame"]').evaluate((frame, muted) => {
    (frame as HTMLIFrameElement).contentWindow?.postMessage({
      source: 'museum-archiv-dino',
      version: 1,
      type: 'DINO_SET_MUTED',
      payload: { muted: !muted },
      extra: true,
    }, location.origin);
  }, initialMuted);
  await game.locator('body').evaluate((muted) => {
    window.postMessage({
      source: 'museum-archiv-dino',
      version: 1,
      type: 'DINO_SET_MUTED',
      payload: { muted: !muted },
    }, location.origin);
  }, initialMuted);
  await page.waitForTimeout(100);
  expect(await game.locator('body').evaluate(() => JSON.parse(window.render_game_to_text()).muted)).toBe(initialMuted);
});

test('begrenzt laufende Zustandsmeldungen auf höchstens vier pro Sekunde', async ({ page }) => {
  await page.addInitScript(() => {
    const testWindow = window as typeof window & { dinoStateTimes?: number[] };
    testWindow.dinoStateTimes = [];
    window.addEventListener('message', (event) => {
      if (event.data?.type === 'DINO_STATE_CHANGED' && event.data.payload?.mode === 'running') {
        testWindow.dinoStateTimes?.push(performance.now());
      }
    });
  });
  await page.goto('pausengame');
  await expect(page.getByRole('button', { name: 'Spiel starten' })).toBeEnabled();
  await page.evaluate(() => { (window as typeof window & { dinoStateTimes?: number[] }).dinoStateTimes = []; });
  await page.getByRole('button', { name: 'Spiel starten' }).click();
  await page.keyboard.press('Space');
  await page.waitForTimeout(1_100);

  const times = await page.evaluate(() => (window as typeof window & { dinoStateTimes?: number[] }).dinoStateTimes ?? []);
  expect(times.length).toBeGreaterThanOrEqual(3);
  expect(times.length).toBeLessThanOrEqual(5);
});

test('bietet Vollbild an und bleibt im kleinen Querformat ohne horizontalen Overflow', async ({ page }) => {
  await page.setViewportSize({ width: 740, height: 390 });
  await page.goto('pausengame');
  await expect(page.getByRole('button', { name: 'Spiel starten' })).toBeEnabled();
  const stage = page.getByTestId('dino-stage');
  await stage.evaluate((element) => {
    element.requestFullscreen = async () => { element.setAttribute('data-fullscreen-requested', 'true'); };
  });
  await page.getByRole('button', { name: 'Vollbild' }).click();
  await expect(stage).toHaveAttribute('data-fullscreen-requested', 'true');
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
  expect(await stage.evaluate((element) => element.getBoundingClientRect().height)).toBeGreaterThanOrEqual(220);
});

test('funktioniert über SPA-Navigation, Browserhistorie und Reload', async ({ page }) => {
  await page.goto('hilfe');
  await page.getByRole('button', { name: 'Hauptmenü' }).click();
  await page.getByRole('menuitem', { name: /Pausengame/ }).click();
  await expect(page).toHaveURL(/\/archiv\/pausengame$/);
  await expect(page.getByRole('button', { name: 'Spiel starten' })).toBeEnabled();

  await page.goBack();
  await expect(page).toHaveURL(/\/archiv\/hilfe$/);
  await page.goForward();
  await expect(page.getByRole('button', { name: 'Spiel starten' })).toBeEnabled();
  await page.reload();
  await expect(page.getByRole('button', { name: 'Spiel starten' })).toBeEnabled();
});

test('verwendet in direkter und eingebetteter Ansicht denselben origin-lokalen Highscore', async ({ page }) => {
  await pinSharedHighScore(page, 0);
  await page.goto('dino/index.html');
  await page.evaluate(() => localStorage.setItem('museumArchiv.dino.highScore.v1', '17'));
  await page.reload();
  await page.waitForFunction(() => typeof window.render_game_to_text === 'function');
  expect(await page.evaluate(() => JSON.parse(window.render_game_to_text()).highScore)).toBe(17);

  await page.goto('pausengame');
  await expect(page.getByText(/Highscore: 17/)).toBeVisible();
});

test('zeigt einen navigierbaren Hostfehler bei fehlendem 1x-Sprite', async ({ page }) => {
  await page.route('**/sprite-1x.png', (route) => route.fulfill({ status: 404, body: '' }));
  await page.goto('pausengame');

  await expect(page.getByRole('alert')).toContainText('Dino-Grafik konnte nicht geladen werden');
  await expect(page.getByRole('button', { name: 'Neu laden' })).toBeEnabled();
});

// Der Host wartet 7 Sekunden auf die Bridge. Die Erwartung braucht spuerbar
// mehr Reserve, weil unter Containerlast schon das iframe-load-Ereignis und
// damit der Start des Timers messbar spaeter eintrifft.
const HOST_TIMEOUT_EXPECT_MS = 15_000;

test('zeigt nach ausbleibender Bridge-Antwort den Host-Timeout', async ({ page }) => {
  // Bewusst transportunabhaengig: ein gueltiges, aber spielfreies Dokument
  // laedt das iframe vollstaendig und antwortet trotzdem nie mit DINO_READY.
  // Ein Abbruch der Modul-URL wuerde dagegen nur im Vite-Dev-Modus greifen.
  await page.route('**/dino/index.html*', (route) => route.fulfill({
    status: 200,
    contentType: 'text/html; charset=utf-8',
    body: '<!doctype html><html lang="de"><head><title>Ohne Spiel</title></head><body></body></html>',
  }));
  await page.goto('pausengame');

  await expect(page.getByRole('alert')).toContainText('antwortet nicht', { timeout: HOST_TIMEOUT_EXPECT_MS });
  await expect(page.getByRole('button', { name: 'Neu laden' })).toBeEnabled();
});

test('zeigt auch bei fehlendem Iframe-Dokument den Host-Timeout', async ({ page }) => {
  await page.route('**/dino/index.html*', (route) => route.fulfill({ status: 404, body: '' }));
  await page.goto('pausengame');

  await expect(page.getByRole('alert')).toContainText('antwortet nicht', { timeout: HOST_TIMEOUT_EXPECT_MS });
  await expect(page.getByRole('button', { name: 'Neu laden' })).toBeEnabled();
});


test('behaelt den gemeinsamen Bestwert ueber geleerten Browserspeicher hinweg', async ({ page }) => {
  // Genau ein Punkt ueber dem aktuellen Bestand: Der Test wird sichtbar, ohne
  // den gemeinsamen Rekord der Entwicklungsumgebung dauerhaft auf einen Wert
  // zu heben, den niemand mehr erspielen kann.
  const endpoint = 'api/v1/pausengame/index.php';
  const current = await (await page.request.get(endpoint)).json() as { high_score: number };
  const score = current.high_score + 1;

  const submitted = await page.request.post(`${endpoint}`, { data: { score } });
  expect(submitted.ok()).toBe(true);
  const stored = (await submitted.json()) as { high_score: number };
  expect(stored.high_score).toBeGreaterThanOrEqual(score);

  await page.goto('pausengame');
  await expect(page.getByRole('button', { name: 'Spiel starten' })).toBeEnabled();

  // Genau der Fall aus der Anforderung: ein anderer Spieler, ein anderes
  // Geraet, ein geleerter Browserspeicher - der Rekord steht trotzdem.
  await page.evaluate(() => localStorage.clear());
  await page.reload();
  // Benannt und datiert: Der Wert ist der beste je auf diesem Server gemeldete.
  await expect(page.getByText(new RegExp(`Rekord aller Spieler: ${stored.high_score} \\(\\d{2}\\.\\d{2}\\.\\d{4}\\)`))).toBeVisible();
});

test('weist unbrauchbare Highscore-Meldungen ab, ohne den Bestand zu aendern', async ({ page }) => {
  const endpoint = 'api/v1/pausengame/index.php';
  const before = await (await page.request.get(endpoint)).json() as { high_score: number };

  for (const payload of [{ score: 'viele' }, { score: -1 }, { score: 1_000_000 }, {}]) {
    const response = await page.request.post(endpoint, { data: payload });
    expect(response.status()).toBe(422);
  }

  const after = await (await page.request.get(endpoint)).json() as { high_score: number };
  expect(after.high_score).toBe(before.high_score);
});


test('behaelt den gemeinsamen Rekord, wenn der lokale Highscore geloescht wird', async ({ page }) => {
  await pinSharedHighScore(page, 4711);
  await page.goto('dino/index.html');
  await page.evaluate(() => localStorage.setItem('museumArchiv.dino.highScore.v1', '30'));

  await page.goto('pausengame');
  await expect(page.getByText(/Rekord aller Spieler: 4711 \(22\.08\.2026\)/)).toBeVisible();

  await page.getByRole('button', { name: 'Highscore löschen' }).click();
  await expect(page.getByRole('dialog')).toContainText('gemeinsame');
  await page.getByRole('button', { name: 'Löschen' }).click();

  // Der eigene Wert ist weg, der gemeinsame Rekord steht weiter.
  await expect(page.getByText(/Rekord aller Spieler: 4711 \(22\.08\.2026\)/)).toBeVisible();
  expect(await page.evaluate(() => localStorage.getItem('museumArchiv.dino.highScore.v1'))).toBeNull();
});
