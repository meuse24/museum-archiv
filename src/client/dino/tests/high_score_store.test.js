import { describe, expect, it, vi } from 'vitest';

import {
  HIGH_SCORE_KEY,
  LEGACY_KEY,
  HighScoreStore,
} from '../src/persistence/high_score_store.js';
import { ScoreManager } from '../src/core/score_manager.js';

function createStorage() {
  const values = new Map();
  return {
    getItem: (key) => values.has(key) ? values.get(key) : null,
    setItem: (key, value) => values.set(key, String(value)),
    removeItem: (key) => values.delete(key),
  };
}

describe('HighScoreStore', () => {
  it('loads, saves and clears visible scores', () => {
    const storage = createStorage();
    const store = new HighScoreStore(storage);
    store.save(42);
    expect(store.load()).toBe(42);
    store.clear();
    expect(store.load()).toBe(0);
  });

  it('migrates the legacy pixel distance once', () => {
    const storage = createStorage();
    storage.setItem(LEGACY_KEY, '400');
    const store = new HighScoreStore(storage);

    expect(store.load()).toBe(10);
    expect(storage.getItem(HIGH_SCORE_KEY)).toBe('10');
    expect(storage.getItem(LEGACY_KEY)).toBeNull();
  });

  it.each(['-1', '1.5', 'NaN', '1000000'])('treats corrupt value %s as zero', (value) => {
    const storage = createStorage();
    storage.setItem(HIGH_SCORE_KEY, value);
    expect(new HighScoreStore(storage).load()).toBe(0);
  });

  it('survives blocked storage', () => {
    const blocked = {
      getItem: vi.fn(() => { throw new Error('blocked'); }),
      setItem: vi.fn(() => { throw new Error('blocked'); }),
      removeItem: vi.fn(() => { throw new Error('blocked'); }),
    };
    const store = new HighScoreStore(blocked);
    expect(store.load()).toBe(0);
    expect(() => store.save(10)).not.toThrow();
    expect(() => store.clear()).not.toThrow();
  });
});

describe('ScoreManager', () => {
  it('persists in visible score units', () => {
    const store = { load: vi.fn(() => 0), save: vi.fn(), clear: vi.fn() };
    const meter = {
      setHighScoreValue: vi.fn(),
      resetHighScore: vi.fn(),
    };
    const manager = new ScoreManager(store);

    expect(manager.saveHighScore(400, meter)).toBe(10);
    expect(store.save).toHaveBeenCalledWith(10);
    expect(meter.setHighScoreValue).toHaveBeenCalledWith(10);
  });
});
