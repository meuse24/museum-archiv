import { expect, test } from '@playwright/test';

type DinoSnapshot = {
  mode: 'idle' | 'running' | 'paused' | 'crashed';
  viewport: { width: number; height: number };
  player: { jumping: boolean; ducking: boolean };
  score: number;
  speed: number;
  muted: boolean;
  slowdown: boolean;
};

async function readSnapshot(page: import('@playwright/test').Page) {
  return page.evaluate(() => {
    const render = (window as typeof window & {
      render_game_to_text?: () => string;
    }).render_game_to_text;
    if (!render) throw new Error('render_game_to_text fehlt');
    return JSON.parse(render()) as DinoSnapshot;
  });
}

async function advanceTime(page: import('@playwright/test').Page, milliseconds: number) {
  await page.evaluate((value) => {
    const advance = (window as typeof window & {
      advanceTime?: (milliseconds: number) => void;
    }).advanceTime;
    if (!advance) throw new Error('advanceTime fehlt im Testmodus');
    advance(value);
  }, milliseconds);
}

/**
 * Zaehlt kontrastierende Pixel im eigentlichen Score-Band rechts oben. Die
 * Himmelsflaeche ist vollstaendig opak; ein Alpha-Test allein wuerde deshalb
 * auch ohne gezeichnete Ziffern bestehen.
 */
async function countScoreBandPixels(page: import('@playwright/test').Page) {
  return page.evaluate(() => {
    const canvas = document.querySelector('canvas');
    if (!canvas) throw new Error('Canvas fehlt');
    const context = canvas.getContext('2d');
    if (!context) throw new Error('2D-Kontext fehlt');
    const ratio = canvas.width / canvas.getBoundingClientRect().width;
    const bandWidth = Math.round(70 * ratio);
    const bandHeight = Math.round(20 * ratio);
    const { data } = context.getImageData(canvas.width - bandWidth, 0, bandWidth, bandHeight);
    let painted = 0;
    for (let i = 0; i < data.length; i += 4) {
      // Der Himmel ist #c5ebff. Die rot gefilterten Ziffern unterscheiden
      // sich deutlich davon; die Schwelle toleriert Canvas-Antialiasing.
      if (data[i + 1] < 180 || data[i + 2] < 180) painted++;
    }
    return painted;
  });
}

test('zeigt im Idle bereits Dino, Boden und den Startscore', async ({ page }) => {
  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  const idle = await readSnapshot(page);
  expect(idle.mode).toBe('idle');
  expect(idle.score).toBe(0);
  expect(await countScoreBandPixels(page)).toBeGreaterThan(0);

  // Kontrollprobe: Der Detektor muss nach dem gezielten Uebermalen wirklich
  // null liefern, bevor der Resize den Idle-Zustand neu zeichnet.
  await page.evaluate(() => {
    const canvas = document.querySelector('canvas');
    const context = canvas?.getContext('2d');
    if (!canvas || !context) throw new Error('Canvas fehlt');
    const ratio = canvas.width / canvas.getBoundingClientRect().width;
    context.save();
    context.resetTransform();
    context.fillStyle = '#c5ebff';
    context.fillRect(canvas.width - Math.round(70 * ratio), 0, Math.round(70 * ratio), Math.round(20 * ratio));
    context.restore();
  });
  expect(await countScoreBandPixels(page)).toBe(0);

  // Auch nach einer Groessenaenderung im Wartezustand bleibt der Score stehen.
  const viewport = page.viewportSize();
  expect(viewport).not.toBeNull();
  await page.setViewportSize({ width: Math.max(320, Math.round(viewport!.width * 0.7)), height: viewport!.height });
  await expect.poll(() => countScoreBandPixels(page)).toBeGreaterThan(0);
  expect((await readSnapshot(page)).mode).toBe('idle');
});

test('liefert den Vite-Einstieg direkt auch über den Verzeichnispfad aus', async ({ page }) => {
  await page.goto('dino/');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  expect(new URL(page.url()).pathname).toBe('/archiv/dino/');
  expect((await readSnapshot(page)).mode).toBe('idle');
});

test('liefert einen beobachtbaren Idle- und Sprungzustand ohne Ressourcenfehler', async ({ page }) => {
  const badResponses: string[] = [];
  page.on('response', (response) => {
    if (response.status() >= 400) badResponses.push(`${response.status()} ${response.url()}`);
  });
  page.on('requestfailed', (request) => {
    badResponses.push(`failed ${request.url()}`);
  });

  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  const idle = await readSnapshot(page);
  expect(idle.mode).toBe('idle');
  expect(idle.viewport.height).toBe(150);
  expect(idle.score).toBe(0);
  if (idle.viewport.width < 600) {
    expect(idle.speed).toBeCloseTo(6 * idle.viewport.width / 600 * 1.2, 5);
  } else {
    expect(idle.speed).toBe(6);
  }

  await page.keyboard.down('Space');
  await advanceTime(page, 100);
  const jumping = await readSnapshot(page);
  expect(jumping.mode).toBe('running');
  expect(jumping.player.jumping).toBe(true);
  await page.keyboard.up('Space');

  expect(badResponses).toEqual([]);
});

test('begrenzt Pointer auf die Spielfläche und verarbeitet einen Tap einmal', async ({ page }, testInfo) => {
  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  await page.mouse.click(1, 1);
  expect((await readSnapshot(page)).mode).toBe('idle');

  const canvas = page.locator('canvas');
  const box = await canvas.boundingBox();
  expect(box).not.toBeNull();
  if (testInfo.project.name.includes('touch')) {
    await page.touchscreen.tap(box!.x + 50, box!.y + 100);
  } else {
    await page.mouse.click(box!.x + 50, box!.y + 100);
  }
  await advanceTime(page, 100);
  const state = await readSnapshot(page);
  expect(state.mode).toBe('running');
  expect(state.player.jumping).toBe(true);
});

test('exponiert advanceTime nicht im Produktionsmodus', async ({ page }) => {
  await page.goto('dino/index.html');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  await expect.poll(() => page.evaluate(() => typeof (window as typeof window & {
    advanceTime?: unknown;
  }).advanceTime)).toBe('undefined');
});

test('öffnet Vollbild mit F ausschließlich aus der fokussierten Spielinteraktion', async ({ page }) => {
  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');
  await page.locator('.runner-container').evaluate((container) => {
    document.documentElement.requestFullscreen = async () => {
      container.setAttribute('data-fullscreen-requested', 'true');
    };
  });
  await page.locator('.runner-container').focus();
  await page.keyboard.press('f');
  await expect(page.locator('.runner-container')).toHaveAttribute('data-fullscreen-requested', 'true');
});

test('liefert mit demselben Seed dieselbe Hindernisfolge', async ({ page }) => {
  const run = async (seed: number) => {
    await page.goto(`dino/index.html?testMode=1&seed=${seed}`);
    await page.waitForFunction(() => typeof (window as typeof window & {
      advanceTime?: unknown;
    }).advanceTime === 'function');
    await page.keyboard.press('Space');
    await advanceTime(page, 3_400);
    return readSnapshot(page);
  };

  const first = await run(12345);
  const second = await run(12345);
  expect(second).toEqual(first);
});

test('persistiert und löscht den sichtbaren Highscore', async ({ page }) => {
  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.evaluate(() => localStorage.clear());
  await page.reload();
  await page.waitForFunction(() => typeof (window as typeof window & {
    advanceTime?: unknown;
  }).advanceTime === 'function');
  await page.locator('.runner-container').focus();
  await page.keyboard.press('Space');
  await page.waitForTimeout(500);
  let crashed = await readSnapshot(page);
  for (let attempt = 0; attempt < 6 && crashed.mode !== 'crashed'; attempt += 1) {
    await advanceTime(page, 5_000);
    crashed = await readSnapshot(page);
  }
  expect(crashed.mode).toBe('crashed');
  expect(crashed.highScore).toBeGreaterThan(0);

  await page.reload();
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');
  expect((await readSnapshot(page)).highScore).toBe(crashed.highScore);

  page.once('dialog', (dialog) => dialog.accept());
  await page.getByRole('button', { name: 'Highscore löschen' }).click();
  expect((await readSnapshot(page)).highScore).toBe(0);
  await page.reload();
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');
  expect((await readSnapshot(page)).highScore).toBe(0);
});

test('Resize während eines aktiven Spiels bleibt fehlerfrei', async ({ page }) => {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));

  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.waitForFunction(() => typeof (window as typeof window & {
    advanceTime?: unknown;
  }).advanceTime === 'function');
  await page.keyboard.press('Space');
  await advanceTime(page, 100);
  await page.evaluate(() => window.dispatchEvent(new Event('resize')));
  await page.waitForTimeout(300);

  expect(errors).toEqual([]);
});

test('persistiert Sound aus und pausiert bei Fokusverlust ohne Auto-Resume', async ({ page }) => {
  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.evaluate(() => localStorage.removeItem('museumArchiv.dino.muted.v1'));
  await page.reload();
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  await page.getByRole('button', { name: 'Sound aus' }).click();
  expect((await readSnapshot(page)).muted).toBe(true);
  await page.reload();
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');
  expect((await readSnapshot(page)).muted).toBe(true);
  await expect(page.getByRole('button', { name: 'Sound an' })).toBeVisible();

  await page.locator('.runner-container').focus();
  await page.keyboard.press('Space');
  await advanceTime(page, 100);
  await page.evaluate(() => window.dispatchEvent(new Event('blur')));
  expect((await readSnapshot(page)).mode).toBe('paused');
  await page.evaluate(() => window.dispatchEvent(new Event('focus')));
  expect((await readSnapshot(page)).mode).toBe('paused');
  await page.keyboard.press('Space');
  expect((await readSnapshot(page)).mode).toBe('running');
});

test('schaltet die sichtbare reduzierte Geschwindigkeit konsistent', async ({ page }) => {
  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  const slowdown = page.getByRole('checkbox', { name: 'Reduzierte Geschwindigkeit' });
  await expect(slowdown).toBeVisible();
  await slowdown.check();

  const state = await readSnapshot(page);
  expect(state.slowdown).toBe(true);
  expect(state.speed).toBeCloseTo(4.2, 5);
});

test('fällt bei einem 2x-Spritefehler ohne Console Error auf 1x zurück', async ({ page }) => {
  const errors: string[] = [];
  page.on('console', (message) => {
    if (message.type() === 'error') errors.push(message.text());
  });
  page.on('pageerror', (error) => errors.push(error.message));
  await page.route('**/sprite-2x.png', (route) => route.fulfill({
    status: 200,
    contentType: 'image/png',
    body: 'kein gültiges PNG',
  }));

  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  expect((await readSnapshot(page)).mode).toBe('idle');
  expect(errors).toEqual([]);
});

test('zeigt bei einem 1x-Spritefehler einen bedienbaren Fehlerzustand', async ({ page }) => {
  await page.route('**/sprite-1x.png', (route) => route.fulfill({ status: 404, body: '' }));
  await page.goto('dino/index.html?testMode=1&seed=12345');

  const error = page.locator('#dino-error');
  await expect(error).toBeVisible({ timeout: 6_000 });
  await expect(error).toContainText('SPRITE_1X_UNAVAILABLE');
  await expect(page.getByRole('button', { name: 'Neu laden' })).toBeEnabled();
});
