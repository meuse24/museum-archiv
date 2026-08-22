import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

const host = process.env.VITE_HOST || 'localhost';
const port = Number(process.env.VITE_PORT || 5173);
const previewPort = Number(process.env.VITE_PREVIEW_PORT || 4173);
const rawBase = process.env.VITE_BASE || '/archiv/';
const proxyTarget = process.env.VITE_PROXY_TARGET || process.env.VITE_API_TARGET || 'http://localhost:8000';
const base = rawBase.endsWith('/') ? rawBase : `${rawBase}/`;
const usePolling = ['1', 'true', 'yes', 'on'].includes(`${process.env.VITE_USE_POLLING ?? ''}`.toLowerCase());
const clientRoot = path.dirname(fileURLToPath(import.meta.url));

// Kennung dieses Builds. Sie haengt an der iframe-URL des Dino-Spiels und
// sorgt dafuer, dass ein neues Deployment nie das zuvor gecachte
// dino/index.html eines Besuchers wiederverwendet - dessen gehashte
// Skript-URLs existieren nach dem Deployment nicht mehr.
const buildId = process.env.VITE_BUILD_ID || Date.now().toString(36);

const httpsFlag = `${process.env.VITE_HTTPS ?? ''}`.toLowerCase();
const useHttps = ['1', 'true', 'yes', 'on'].includes(httpsFlag);
const certPath = process.env.VITE_HTTPS_CERT || '/etc/apache2/ssl/museum-archiv.crt';
const keyPath = process.env.VITE_HTTPS_KEY || '/etc/apache2/ssl/museum-archiv.key';

let https: { key: Buffer; cert: Buffer } | undefined;
if (useHttps) {
  try {
    https = {
      key: fs.readFileSync(keyPath),
      cert: fs.readFileSync(certPath),
    };
  } catch (err) {
    console.warn('HTTPS requested but cert/key not readable, falling back to HTTP', err);
    https = undefined;
  }
}

export default defineConfig({
  base,
  plugins: [react()],
  define: {
    __BUILD_ID__: JSON.stringify(buildId),
  },
  build: {
    outDir: '../../dist',
    emptyOutDir: false,
    sourcemap: false,
    assetsInlineLimit: 0,
    rollupOptions: {
      input: {
        app: path.resolve(clientRoot, 'index.html'),
        dino: path.resolve(clientRoot, 'dino/index.html'),
      },
      output: {
        manualChunks(id) {
          if (!id.includes('node_modules')) return undefined;
          if (id.includes('@mui')) return 'vendor-mui';
          if (id.includes('@emotion')) return 'vendor-emotion';
          if (id.includes('@tanstack')) return 'vendor-tanstack';
          if (id.includes('react-router')) return 'vendor-react-router';
          if (id.includes('react')) return 'vendor-react';
          if (id.includes('zod')) return 'vendor-zod';
          return 'vendor';
        },
      },
    },
  },
  server: {
    host,
    port,
    https,
    // Der optionale Playwright-Container erreicht Vite ueber den Compose-
    // Servicenamen. Andere Hostnamen bleiben weiterhin gesperrt.
    allowedHosts: ['frontend'],
    watch: {
      usePolling,
      interval: usePolling ? 300 : undefined,
    },
    proxy: {
      '/uploads': {
        target: proxyTarget,
        changeOrigin: true,
        secure: false,
      },
      '/archiv/api': {
        target: proxyTarget,
        changeOrigin: true,
        secure: false,
        rewrite: (path) => path.replace(/^\/archiv/, ''),
      },
      '/api': {
        target: proxyTarget,
        changeOrigin: true,
        secure: false,
      },
    },
  },
  preview: {
    host,
    port: previewPort,
    https,
    proxy: {
      '/uploads': {
        target: proxyTarget,
        changeOrigin: true,
        secure: false,
      },
      '/archiv/api': {
        target: proxyTarget,
        changeOrigin: true,
        secure: false,
        rewrite: (path) => path.replace(/^\/archiv/, ''),
      },
      '/api': {
        target: proxyTarget,
        changeOrigin: true,
        secure: false,
      },
    },
  },
});
