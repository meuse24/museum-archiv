import { describe, expect, it, vi } from 'vitest';

import { AudioManager, MUTE_KEY } from '../src/core/audio_manager.js';

function storage(initial = new Map()) {
  return {
    getItem: (key) => initial.get(key) ?? null,
    setItem: (key, value) => initial.set(key, String(value)),
  };
}

describe('AudioManager', () => {
  it('does not create audio before user interaction', () => {
    const manager = new AudioManager({}, storage());
    expect(manager.audioContext).toBeNull();
  });

  it('persists mute state and stops active sounds', () => {
    const values = new Map();
    const manager = new AudioManager({}, storage(values));
    manager.generatedSoundFx = { stopAll: vi.fn() };
    manager.setMuted(true);
    expect(values.get(MUTE_KEY)).toBe('1');
    expect(manager.generatedSoundFx.stopAll).toHaveBeenCalled();
    expect(new AudioManager({}, storage(values)).isMuted()).toBe(true);
  });
});
