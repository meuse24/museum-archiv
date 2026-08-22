import { describe, expect, it, vi } from 'vitest';

import { AssetManager, DinoAssetError } from '../src/core/asset_manager.js';

function image(naturalWidth) {
  const element = document.createElement('img');
  Object.defineProperty(element, 'naturalWidth', { configurable: true, value: naturalWidth });
  return element;
}

describe('AssetManager', () => {
  it('loads valid sprites', async () => {
    const loadImage = vi.fn()
      .mockResolvedValueOnce(image(1200))
      .mockResolvedValueOnce(image(2400));
    const manager = new AssetManager(loadImage);
    await expect(manager.loadImages()).resolves.toBeUndefined();
    expect(manager.getRunnerImageSprite()).toBeInstanceOf(HTMLImageElement);
  });

  it('falls back to 1x when 2x is invalid', async () => {
    const one = image(1200);
    const loadImage = vi.fn()
      .mockResolvedValueOnce(one)
      .mockRejectedValueOnce(new DinoAssetError('ASSET_TIMEOUT', 'timeout'));
    const manager = new AssetManager(loadImage);
    await manager.loadImages();
    expect(manager.getRunnerImageSprite()).toBe(one);
  });

  it('fails visibly when 1x is invalid', async () => {
    const loadImage = vi.fn().mockRejectedValue(
      new DinoAssetError('SPRITE_1X_UNAVAILABLE', 'fehlt'),
    );
    await expect(new AssetManager(loadImage).loadImages()).rejects.toMatchObject({
      code: 'SPRITE_1X_UNAVAILABLE',
    });
  });
});
