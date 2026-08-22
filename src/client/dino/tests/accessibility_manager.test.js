import { describe, expect, it, vi } from 'vitest';

import { AccessibilityManager } from '../src/core/accessibility_manager.js';

describe('AccessibilityManager config snapshots', () => {
  it('applies slow mode without mutating shared defaults', () => {
    const base = Object.freeze({ clearTime: 3000, speed: 6 });
    const normal = Object.freeze({ speed: 6, gapCoefficient: 0.6 });
    const slow = Object.freeze({ speed: 4.2, gapCoefficient: 0.3 });
    const manager = new AccessibilityManager({ ...base, ...normal }, base, normal, slow);
    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.checked = true;
    manager.setA11yElements(document.createElement('span'), document.createElement('label'), checkbox, document.createElement('span'));
    const callbacks = {
      isActivated: () => false,
      isCrashed: () => false,
      isPlaying: () => false,
      enableGeneratedSoundFx: vi.fn(),
      updateConfig: vi.fn(),
      setSpeed: vi.fn(),
      enableSlowConfigOnTRex: vi.fn(),
      adjustObstacleSpeed: vi.fn(),
    };

    manager.enableAudioCues(callbacks);

    expect(manager.hasSlowdown).toBe(true);
    expect(callbacks.updateConfig).toHaveBeenLastCalledWith(expect.objectContaining({ speed: 4.2, gapCoefficient: 0.3 }));
    expect(base).toEqual({ clearTime: 3000, speed: 6 });
    expect(normal).toEqual({ speed: 6, gapCoefficient: 0.6 });
  });

  it('allows the visible speed option without enabling audio cues', () => {
    const base = Object.freeze({ clearTime: 3000, speed: 6 });
    const normal = Object.freeze({ speed: 6 });
    const slow = Object.freeze({ speed: 4.2 });
    const manager = new AccessibilityManager({ ...base, ...normal }, base, normal, slow);
    const checkbox = document.createElement('input');
    checkbox.checked = true;
    manager.setA11yElements(document.createElement('span'), document.createElement('label'), checkbox, document.createElement('span'));
    const callbacks = {
      isPlaying: () => false,
      updateConfig: vi.fn(),
      setSpeed: vi.fn(),
      enableSlowConfigOnTRex: vi.fn(),
      adjustObstacleSpeed: vi.fn(),
    };

    manager.toggleSpeed(callbacks);

    expect(manager.hasSlowdown).toBe(true);
    expect(manager.hasAudioCues).toBe(false);
    expect(callbacks.setSpeed).toHaveBeenCalledWith(4.2);
  });
});
