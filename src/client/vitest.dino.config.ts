import { defineConfig } from 'vitest/config';

export default defineConfig({
  test: {
    environment: 'jsdom',
    setupFiles: './dino/tests/setup.js',
    include: ['dino/tests/**/*.test.js'],
    exclude: ['e2e/**'],
    globals: true,
  },
});
