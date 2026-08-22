import { describe, expect, it, vi } from 'vitest';

import { LayoutManager } from '../src/core/layout_manager.js';

describe('LayoutManager', () => {
  it('can resize an active game after the real container is created', () => {
    const outer = document.createElement('div');
    const container = document.createElement('div');
    Object.defineProperty(outer, 'offsetWidth', { value: 393 });
    document.body.append(outer);
    const canvas = document.createElement('canvas');
    const manager = new LayoutManager(outer, {});
    manager.attach(container, canvas);

    manager.adjustDimensions(
      { updateCanvasSize: vi.fn(), updateEntities: vi.fn() },
    );

    expect(container.style.width).toBe('393px');
  });

  it('does not mutate shared default dimensions', () => {
    const outer = document.createElement('div');
    Object.defineProperty(outer, 'offsetWidth', { value: 393 });
    const first = new LayoutManager(outer, {});
    first.attach(document.createElement('div'), document.createElement('canvas'));
    first.adjustDimensions({ updateCanvasSize() {}, updateEntities() {} });

    const second = new LayoutManager(outer, {});
    expect(second.getDimensions()).toEqual({ width: 600, height: 150 });
  });
});
