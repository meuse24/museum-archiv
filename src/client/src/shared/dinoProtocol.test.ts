import { describe, expect, it } from 'vitest';

import {
  DINO_PROTOCOL_SOURCE,
  DINO_PROTOCOL_VERSION,
  isDinoChildMessage,
  isDinoParentMessage,
  isGameStateSnapshot,
} from './dinoProtocol';

const envelope = {
  source: DINO_PROTOCOL_SOURCE,
  version: DINO_PROTOCOL_VERSION,
};

const snapshot = {
  coordinateSystem: 'logical canvas pixels; origin top-left; x right; y down',
  mode: 'running',
  viewport: { width: 600, height: 150 },
  player: { x: 0, y: 93, jumping: false, ducking: false },
  obstacles: [{ type: 'cactusSmall', x: 540, y: 105, width: 17, height: 35 }],
  score: 42,
  highScore: 80,
  sharedHighScore: 80,
  sharedHighScoreAt: '2026-08-22T12:00:00+00:00',
  speed: 6.2,
  slowdown: false,
  muted: true,
} as const;

describe('Dino-Protokoll', () => {
  it('akzeptiert ausschließlich bekannte Parent-Nachrichten mit exakter Payload', () => {
    expect(isDinoParentMessage({ ...envelope, type: 'DINO_PAUSE' })).toBe(true);
    expect(isDinoParentMessage({ ...envelope, type: 'DINO_SET_MUTED', payload: { muted: true } })).toBe(true);
    expect(isDinoParentMessage({ ...envelope, type: 'DINO_PAUSE', payload: {} })).toBe(false);
    expect(isDinoParentMessage({ ...envelope, type: 'DINO_SET_MUTED', payload: { muted: 1 } })).toBe(false);
    expect(isDinoParentMessage({ ...envelope, type: 'DINO_UNKNOWN' })).toBe(false);
  });

  it('verwirft falsche Herkunft, Version und Zusatzfelder', () => {
    expect(isDinoParentMessage({ ...envelope, source: 'fremd', type: 'DINO_PAUSE' })).toBe(false);
    expect(isDinoParentMessage({ ...envelope, version: 2, type: 'DINO_PAUSE' })).toBe(false);
    expect(isDinoParentMessage({ ...envelope, type: 'DINO_PAUSE', extra: true })).toBe(false);
  });

  it('validiert den vollständigen sichtbaren Spielzustand rekursiv', () => {
    expect(isGameStateSnapshot(snapshot)).toBe(true);
    expect(isGameStateSnapshot({ ...snapshot, sharedHighScore: 0, sharedHighScoreAt: null })).toBe(true);
    expect(isGameStateSnapshot({ ...snapshot, sharedHighScoreAt: 'irgendwann' })).toBe(false);
    expect(isGameStateSnapshot({ ...snapshot, sharedHighScoreAt: '' })).toBe(false);
    expect(isGameStateSnapshot({ ...snapshot, sharedHighScore: -1 })).toBe(false);
    expect(isGameStateSnapshot({ ...snapshot, sharedHighScore: 1.5 })).toBe(false);
    expect(isGameStateSnapshot({ ...snapshot, player: { ...snapshot.player, x: Number.NaN } })).toBe(false);
    expect(isGameStateSnapshot({ ...snapshot, viewport: { ...snapshot.viewport, extra: 1 } })).toBe(false);
    expect(isGameStateSnapshot({ ...snapshot, obstacles: [{ ...snapshot.obstacles[0], width: 0 }] })).toBe(false);
  });

  it('akzeptiert valide Child-Nachrichten und begrenzt Fehlerdaten', () => {
    expect(isDinoChildMessage({ ...envelope, type: 'DINO_READY', payload: { muted: false, highScore: 4 } })).toBe(true);
    expect(isDinoChildMessage({ ...envelope, type: 'DINO_STATE_CHANGED', payload: snapshot })).toBe(true);
    expect(isDinoChildMessage({ ...envelope, type: 'DINO_ERROR', payload: { code: 'INIT_FAILED', message: 'Start fehlgeschlagen.' } })).toBe(true);
    expect(isDinoChildMessage({ ...envelope, type: 'DINO_ERROR', payload: { code: 'SECRET', message: 'x' } })).toBe(false);
    expect(isDinoChildMessage({ ...envelope, type: 'DINO_ERROR', payload: { code: 'INIT_FAILED', message: 'x'.repeat(201) } })).toBe(false);
  });
});
