import { expect, test } from '@playwright/test';

type DinoSnapshot = {
  mode: 'idle' | 'running' | 'paused' | 'crashed';
  viewport: { width: number; height: number };
  player: { jumping: boolean; ducking: boolean };
  score: number;
  highScore: number;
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

/** Himmelfarbe aus dino/src/config/palette.js. */
const SKY_COLOR = '#c5ebff';

/** Obere Zone des Canvas, in der Score und Highscore stehen. */
const SCORE_BAND_HEIGHT = 20;

/**
 * Zaehlt die Ziffernpixel im Score-Band. Gemessen wird ueber die volle
 * Canvasbreite: Wo die Ziffern genau sitzen, haengt von der Skalierung ab, und
 * die faellt je nach Engine unterschiedlich aus.
 *
 * Ein Pixel zaehlt, wenn es deckend und deutlich dunkler als Himmel und Sonne
 * ist. Beides ist noetig: Der Farbton taugt nicht, weil `canvasCtx.filter`
 * nicht in jeder Engine wirkt und die Ziffern dann grau statt rot erscheinen;
 * die Deckung ist noetig, weil unbemalte Canvasflaeche als durchsichtiges
 * Schwarz zurueckkommt und sonst als Ziffer durchginge.
 */
async function countScoreBandPixels(page: import('@playwright/test').Page) {
  return page.evaluate((bandHeight) => {
    const canvas = document.querySelector('canvas');
    if (!canvas) throw new Error('Canvas fehlt');
    const context = canvas.getContext('2d');
    if (!context) throw new Error('2D-Kontext fehlt');
    const ratio = canvas.width / canvas.getBoundingClientRect().width;
    const { data } = context.getImageData(0, 0, canvas.width, Math.round(bandHeight * ratio));
    let painted = 0;
    for (let i = 0; i < data.length; i += 4) {
      if (data[i + 3] < 250) continue;
      // Die Schwelle toleriert Canvas-Antialiasing an den Ziffernkanten.
      const luminance = 0.2126 * data[i] + 0.7152 * data[i + 1] + 0.0722 * data[i + 2];
      if (luminance < 180) painted++;
    }
    return painted;
  }, SCORE_BAND_HEIGHT);
}

const HIGHSCORE_ENDPOINT = '**/api/v1/pausengame/index.php*';

// Die Standalone-Suite laeuft ohne Backend. Der gemeinsame Bestwert wird
// deshalb neutral beantwortet; einzelne Tests ueberschreiben das gezielt.
test.beforeEach(async ({ page }) => {
  await page.route(HIGHSCORE_ENDPOINT, (route) => route.fulfill({
    status: 200,
    contentType: 'application/json; charset=utf-8',
    body: JSON.stringify({ high_score: 0, updated_at: null }),
  }));
});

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
  await page.evaluate(({ sky, bandHeight }) => {
    const canvas = document.querySelector('canvas');
    const context = canvas?.getContext('2d');
    if (!canvas || !context) throw new Error('Canvas fehlt');
    const ratio = canvas.width / canvas.getBoundingClientRect().width;
    context.save();
    context.resetTransform();
    context.fillStyle = sky;
    context.fillRect(0, 0, canvas.width, Math.round(bandHeight * ratio));
    context.restore();
  }, { sky: SKY_COLOR, bandHeight: SCORE_BAND_HEIGHT });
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

test('nimmt Zeigereingaben auf der ganzen Fläche an und verarbeitet einen Tap einmal', async ({ page }, testInfo) => {
  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  const isTouch = testInfo.project.name.includes('touch');
  const activate = async (x: number, y: number) => {
    if (isTouch) await page.touchscreen.tap(x, y);
    else await page.mouse.click(x, y);
  };

  // Weit weg vom Spielfeld, oben links in der Ecke: Wer auf einem kleinen
  // Bildschirm spielt, soll den Dino nicht mit dem eigenen Finger verdecken.
  await activate(5, 5);
  await advanceTime(page, 100);
  const state = await readSnapshot(page);
  expect(state.mode).toBe('running');
  expect(state.player.jumping).toBe(true);

  const canvas = page.locator('canvas');
  const box = await canvas.boundingBox();
  expect(box).not.toBeNull();
  await activate(box!.x + 50, box!.y + 100);
  await advanceTime(page, 100);
  expect((await readSnapshot(page)).mode).toBe('running');
});

test('nimmt auch Wischgesten neben dem Spielfeld an', async ({ page }) => {
  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  // Synthetische Zeigerereignisse mit pointerType 'touch': Playwright erzeugt
  // keine Wischgesten, die Auswertung liegt aber ohnehin im InputManager.
  const pointer = (type: string, y: number) => page.evaluate(({ eventType, clientY }) => {
    document.body.dispatchEvent(new PointerEvent(eventType, {
      pointerId: 7, pointerType: 'touch', isPrimary: true, bubbles: true, cancelable: true,
      clientX: 10, clientY,
    }));
  }, { eventType: type, clientY: y });

  // Wisch nach oben am linken Rand, weit weg vom Spielfeld: springen.
  await pointer('pointerdown', 200);
  await pointer('pointermove', 150);
  await pointer('pointerup', 150);
  await advanceTime(page, 100);
  const jumped = await readSnapshot(page);
  expect(jumped.mode).toBe('running');
  expect(jumped.player.jumping).toBe(true);

  // Wisch nach unten: ducken, solange der Finger liegt. Der Sprung muss dafuer
  // beendet sein.
  await advanceTime(page, 1500);
  await pointer('pointerdown', 150);
  await pointer('pointermove', 220);
  await advanceTime(page, 100);
  expect((await readSnapshot(page)).player.ducking).toBe(true);

  await pointer('pointerup', 220);
  await advanceTime(page, 100);
  expect((await readSnapshot(page)).player.ducking).toBe(false);
});

test('behandelt Bedienelemente als Bedienelemente und nicht als Sprung', async ({ page }, testInfo) => {
  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  const isTouch = testInfo.project.name.includes('touch');
  const activate = async (locator: ReturnType<typeof page.locator>) => {
    if (!isTouch) {
      await locator.click();
      return;
    }
    const box = await locator.boundingBox();
    expect(box).not.toBeNull();
    await page.touchscreen.tap(box!.x + box!.width / 2, box!.y + box!.height / 2);
  };

  await activate(page.locator('#toggle-sound'));
  expect((await readSnapshot(page)).muted).toBe(true);
  expect((await readSnapshot(page)).mode).toBe('idle');

  // Die Beschriftung gehoert zur Option: Ein Klick darauf schaltet sie und
  // darf nicht zusaetzlich das Spiel starten.
  await activate(page.locator('.slow-speed-option'));
  const afterLabel = await readSnapshot(page);
  expect(afterLabel.slowdown).toBe(true);
  expect(afterLabel.mode).toBe('idle');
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


test('zeigt den gemeinsamen Bestwert des Servers an', async ({ page }) => {
  await page.route(HIGHSCORE_ENDPOINT, (route) => route.fulfill({
    status: 200,
    contentType: 'application/json; charset=utf-8',
    body: JSON.stringify({ high_score: 4242, updated_at: '2026-08-22T12:00:00+00:00' }),
  }));

  // Bewusst ohne testMode: Der gemeinsame Bestwert bleibt im
  // deterministischen Modus abgeschaltet.
  await page.goto('dino/index.html');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  await expect.poll(async () => (await readSnapshot(page)).highScore).toBe(4242);
  expect(await countScoreBandPixels(page)).toBeGreaterThan(0);
});

test('meldet einen eigenen Rekord an den Server', async ({ page }) => {
  const submitted: number[] = [];
  await page.route(HIGHSCORE_ENDPOINT, async (route) => {
    const request = route.request();
    if (request.method() === 'POST') {
      const body = JSON.parse(request.postData() ?? '{}') as { score?: number };
      if (typeof body.score === 'number') submitted.push(body.score);
      await route.fulfill({
        status: 200,
        contentType: 'application/json; charset=utf-8',
        body: JSON.stringify({ high_score: body.score ?? 0, updated_at: '2026-08-22T12:00:00+00:00' }),
      });
      return;
    }
    await route.fulfill({
      status: 200,
      contentType: 'application/json; charset=utf-8',
      body: JSON.stringify({ high_score: 0, updated_at: null }),
    });
  });

  await page.goto('dino/index.html');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');
  await page.evaluate(() => localStorage.setItem('museumArchiv.dino.highScore.v1', '0'));

  // Ein echter Lauf bis zum Aufprall: ohne testMode gibt es keine
  // Zeitsteuerung, deshalb wird der Dino bewusst nicht gerettet.
  await page.locator('.runner-container').click();
  await page.keyboard.press('Space');
  await expect.poll(async () => (await readSnapshot(page)).mode, { timeout: 20_000 }).toBe('crashed');

  await expect.poll(() => submitted.length, { timeout: 5_000 }).toBeGreaterThan(0);
  expect(submitted.every((score) => Number.isInteger(score) && score >= 0)).toBe(true);
});

test('startet und laeuft auch ohne erreichbaren Highscore-Server', async ({ page }) => {
  await page.route(HIGHSCORE_ENDPOINT, (route) => route.abort('failed'));

  await page.goto('dino/index.html?testMode=1&seed=12345');
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  const idle = await readSnapshot(page);
  expect(idle.mode).toBe('idle');
  expect(idle.highScore).toBe(0);

  await page.locator('.runner-container').click();
  await page.keyboard.press('Space');
  await advanceTime(page, 500);
  expect((await readSnapshot(page)).mode).toBe('running');
});


test('zeichnet den nachgereichten Serverwert ohne Ziffernrest darunter', async ({ page }) => {
  // Sechsstellig und bewusst ohne gemeinsame Ziffern mit dem lokalen Wert:
  // Der Text rueckt dadurch nicht nur um, die neuen Ziffern koennen die alten
  // auch nicht zufaellig verdecken.
  await page.route(HIGHSCORE_ENDPOINT, async (route) => {
    await new Promise((resolve) => setTimeout(resolve, 900));
    await route.fulfill({
      status: 200,
      contentType: 'application/json; charset=utf-8',
      body: JSON.stringify({ high_score: 956475, updated_at: '2026-08-22T12:00:00+00:00' }),
    });
  });

  await page.goto('dino/index.html');
  await page.evaluate(() => localStorage.setItem('museumArchiv.dino.highScore.v1', '11111'));
  await page.reload();
  await page.waitForFunction(() => typeof (window as typeof window & {
    render_game_to_text?: unknown;
  }).render_game_to_text === 'function');

  // Erst steht der eigene Wert im Bild, dann kommt der Serverwert dazu.
  expect((await readSnapshot(page)).highScore).toBe(11111);
  await expect.poll(async () => (await readSnapshot(page)).highScore, { timeout: 10_000 }).toBe(956475);
  const afterUpdate = await countScoreBandPixels(page);

  // Referenz aus demselben Dokument: Ein Resize baut den Frame vollstaendig
  // neu auf. Zurueck auf die Ausgangsgroesse ist die Geometrie wieder
  // identisch, sodass sich beide Messungen direkt vergleichen lassen.
  const viewport = page.viewportSize();
  if (!viewport) throw new Error('Viewport fehlt');
  await page.setViewportSize({ width: viewport.width - 40, height: viewport.height });
  await page.setViewportSize(viewport);
  await expect.poll(async () => (await readSnapshot(page)).viewport.width, { timeout: 5_000 })
    .toBe((await readSnapshot(page)).viewport.width);
  await page.waitForTimeout(500);
  const reference = await countScoreBandPixels(page);

  expect(reference).toBeGreaterThan(0);
  expect(afterUpdate).toBe(reference);
});
