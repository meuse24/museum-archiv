import { vi } from 'vitest';

const noop = () => {};

const createContext = () => new Proxy(
  {
    canvas: null,
    measureText: () => ({ width: 0 }),
    createLinearGradient: () => ({ addColorStop: noop }),
  },
  {
    get(target, property) {
      if (property in target) return target[property];
      return noop;
    },
    set(target, property, value) {
      target[property] = value;
      return true;
    },
  },
);

Object.defineProperty(HTMLCanvasElement.prototype, 'getContext', {
  configurable: true,
  value: vi.fn(function getContext() {
    const context = createContext();
    context.canvas = this;
    return context;
  }),
});

Object.defineProperty(window, 'devicePixelRatio', {
  configurable: true,
  value: 1,
});
