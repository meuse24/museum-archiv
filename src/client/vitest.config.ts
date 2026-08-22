import { configDefaults, defineConfig } from 'vitest/config';

export default defineConfig({
  // Entspricht dem Produktions-Define aus vite.config.ts.
  define: {
    __BUILD_ID__: JSON.stringify('test'),
  },
  test: {
    environment: 'jsdom',
    setupFiles: './src/test/setup.ts',
    globals: true,
    exclude: [...configDefaults.exclude, 'e2e/**', 'dino/**'],
  },
});
