import { afterEach, describe, expect, it, vi } from 'vitest';

import {
  configureTestEnvironment,
  installTestApi,
  mulberry32,
} from '../src/testing/test_api.js';

afterEach(() => {
  delete window.advanceTime;
  delete window.render_game_to_text;
});

describe('deterministic test API', () => {
  it('generates identical sequences for the same seed', () => {
    const first = mulberry32(12345);
    const second = mulberry32(12345);

    expect([first(), first(), first()]).toEqual([second(), second(), second()]);
  });

  it('rejects invalid test seeds', () => {
    expect(() => configureTestEnvironment('?testMode=1&seed=-1')).toThrow(
      'Der Test-Seed',
    );
  });

  it('advances only complete fixed frames and keeps the remainder', () => {
    const environment = configureTestEnvironment('?testMode=1&seed=7');
    const runner = {
      advanceFrame: vi.fn(),
      getStateSnapshot: () => ({ mode: 'idle' }),
    };
    installTestApi(runner, environment);

    window.advanceTime(10);
    expect(runner.advanceFrame).not.toHaveBeenCalled();
    window.advanceTime(7);
    expect(runner.advanceFrame).toHaveBeenCalledTimes(1);
    expect(JSON.parse(window.render_game_to_text())).toEqual({ mode: 'idle' });
  });

  it('does not expose mutable hooks in production mode', () => {
    const runner = {
      advanceFrame: vi.fn(),
      getStateSnapshot: () => ({ mode: 'idle' }),
    };
    installTestApi(runner, configureTestEnvironment(''));

    expect(window.advanceTime).toBeUndefined();
    expect(window.render_game_to_text).toBeTypeOf('function');
  });
});
