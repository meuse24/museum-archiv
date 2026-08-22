import { describe, expect, it } from 'vitest';

import { DEFAULT_DIMENSIONS } from '../src/config/constants.js';
import { defaultTrexConfig } from '../src/entities/trex.js';
import { Trex } from '../src/entities/trex.js';
import { spriteDefinitionByType } from '../src/config/offline_sprite_definitions.js';

describe('shared defaults', () => {
  it('freezes dimensions and Trex defaults', () => {
    expect(Object.isFrozen(DEFAULT_DIMENSIONS)).toBe(true);
    expect(Object.isFrozen(defaultTrexConfig)).toBe(true);
    expect(() => { DEFAULT_DIMENSIONS.width = 1; }).toThrow();
    expect(() => { defaultTrexConfig.width = 1; }).toThrow();
    expect(DEFAULT_DIMENSIONS.width).toBe(600);
    expect(defaultTrexConfig.width).toBe(44);
  });

  it('keeps a second Trex instance on normal defaults after a slow instance', () => {
    let slowdown = true;
    const provider = {
      getRunnerImageSprite: () => document.createElement('img'),
      getConfig: () => ({ bottomPad: 10 }),
      getSpriteDefinition: () => spriteDefinitionByType.original,
      hasSlowdown: slowdown,
    };
    const first = new Trex(document.createElement('canvas'), spriteDefinitionByType.original.ldpi.tRex, provider);
    first.enableSlowConfig();
    expect(first.config.gravity).toBe(0.25);

    slowdown = false;
    provider.hasSlowdown = false;
    const second = new Trex(document.createElement('canvas'), spriteDefinitionByType.original.ldpi.tRex, provider);
    expect(second.config.gravity).toBe(0.6);
    expect(defaultTrexConfig).not.toHaveProperty('gravity');
  });
});
