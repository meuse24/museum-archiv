import { afterEach, describe, expect, it, vi } from 'vitest';

import { GameLoopController } from '../src/core/game_loop_controller.js';

const normal = { speed: 6, mobileSpeedCoefficient: 1.2 };
const slow = { speed: 4.2, mobileSpeedCoefficient: 1.5 };

describe('GameLoopController', () => {
  afterEach(() => vi.unstubAllGlobals());
  it.each([
    [393, false, normal, 6, 4.716],
    [600, false, normal, 6, 6],
    [393, true, slow, 4.2, 4.2],
    [600, true, slow, 4.2, 4.2],
  ])('calculates width %s slowdown %s', (width, slowdown, config, speed, expected) => {
    const controller = new GameLoopController(config, () => slowdown, () => ({ width, height: 150 }));
    controller.setSpeed(speed);
    expect(controller.getCurrentSpeed()).toBeCloseTo(expected, 6);
  });

  it('uses an updated config snapshot', () => {
    const controller = new GameLoopController(normal, () => false, () => ({ width: 393, height: 150 }));
    controller.updateConfig({ ...normal, mobileSpeedCoefficient: 1 });
    controller.setSpeed(6);
    expect(controller.getCurrentSpeed()).toBeCloseTo(3.93, 6);
  });

  it('does not apply the mobile coefficient repeatedly during acceleration', () => {
    const controller = new GameLoopController(normal, () => false, () => ({ width: 393, height: 150 }));
    controller.setSpeed(6);
    controller.setSpeed(controller.getCurrentSpeed() + 0.001);
    expect(controller.getCurrentSpeed()).toBeCloseTo(4.717, 6);
  });

  it('can schedule again after stopping a pending frame', () => {
    const callbacks = [];
    vi.stubGlobal('requestAnimationFrame', vi.fn((callback) => {
      callbacks.push(callback);
      return callbacks.length;
    }));
    vi.stubGlobal('cancelAnimationFrame', vi.fn());
    const controller = new GameLoopController(normal, () => false, () => ({ width: 600, height: 150 }));

    controller.scheduleNextUpdate(vi.fn());
    controller.stop();
    controller.scheduleNextUpdate(vi.fn());

    expect(requestAnimationFrame).toHaveBeenCalledTimes(2);
  });
});
