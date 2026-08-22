import { describe, expect, it, vi } from 'vitest';

import { InputEventType, InputManager } from '../src/input/input_manager.js';

function pointer(type, target, properties = {}) {
  const event = new MouseEvent(type, { bubbles: true, cancelable: true });
  const values = {
    pointerId: 1,
    pointerType: 'touch',
    clientX: 20,
    clientY: 20,
    ...properties,
  };
  for (const [key, value] of Object.entries(values)) {
    Object.defineProperty(event, key, { configurable: true, value });
  }
  target.dispatchEvent(event);
}

function setup() {
  const container = document.createElement('div');
  const canvas = document.createElement('canvas');
  const button = document.createElement('button');
  container.append(canvas);
  document.body.append(container, button);
  const callback = vi.fn();
  const manager = new InputManager(container, canvas, callback);
  manager.startListening();
  return { button, callback, canvas, container, manager };
}

describe('InputManager', () => {
  it('emits exactly one semantic tap inside the canvas', () => {
    const { callback, canvas, manager } = setup();
    pointer('pointerdown', canvas);
    pointer('pointerup', canvas);

    expect(callback.mock.calls.map(([event]) => [event.type, event.value])).toEqual([
      [InputEventType.JUMP, true],
      [InputEventType.JUMP, false],
    ]);
    manager.destroy();
  });

  it('ignores outside and second simultaneous pointers', () => {
    const { button, callback, canvas, manager } = setup();
    pointer('pointerdown', button);
    pointer('pointerup', button);
    pointer('pointerdown', canvas);
    pointer('pointerdown', canvas, { pointerId: 2 });
    pointer('pointerup', canvas, { pointerId: 2 });
    expect(callback).not.toHaveBeenCalled();
    manager.destroy();
  });

  it('ends ducking on pointercancel and removes listeners on destroy', () => {
    const { callback, canvas, manager } = setup();
    pointer('pointerdown', canvas);
    pointer('pointermove', canvas, { clientY: 60 });
    pointer('pointercancel', canvas, { clientY: 60 });
    expect(callback.mock.calls.map(([event]) => [event.type, event.value])).toEqual([
      [InputEventType.DUCK, true],
      [InputEventType.DUCK, false],
    ]);
    callback.mockClear();
    manager.destroy();
    pointer('pointerdown', canvas);
    pointer('pointerup', canvas);
    expect(callback).not.toHaveBeenCalled();
  });
});
