var _a, _b;
import fs from 'fs';
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
var host = process.env.VITE_HOST || 'localhost';
var port = Number(process.env.VITE_PORT || 5173);
var previewPort = Number(process.env.VITE_PREVIEW_PORT || 4173);
var rawBase = process.env.VITE_BASE || '/archiv/';
var proxyTarget = process.env.VITE_PROXY_TARGET || process.env.VITE_API_TARGET || 'http://localhost:8000';
var base = rawBase.endsWith('/') ? rawBase : "".concat(rawBase, "/");
var usePolling = ['1', 'true', 'yes', 'on'].includes("".concat((_a = process.env.VITE_USE_POLLING) !== null && _a !== void 0 ? _a : '').toLowerCase());
var httpsFlag = "".concat((_b = process.env.VITE_HTTPS) !== null && _b !== void 0 ? _b : '').toLowerCase();
var useHttps = ['1', 'true', 'yes', 'on'].includes(httpsFlag);
var certPath = process.env.VITE_HTTPS_CERT || '/etc/apache2/ssl/museum-archiv.crt';
var keyPath = process.env.VITE_HTTPS_KEY || '/etc/apache2/ssl/museum-archiv.key';
var https;
if (useHttps) {
    try {
        https = {
            key: fs.readFileSync(keyPath),
            cert: fs.readFileSync(certPath),
        };
    }
    catch (err) {
        console.warn('HTTPS requested but cert/key not readable, falling back to HTTP', err);
        https = undefined;
    }
}
export default defineConfig({
    base: base,
    plugins: [react()],
    build: {
        outDir: '../../dist',
        emptyOutDir: false,
        rollupOptions: {
            output: {
                manualChunks: function (id) {
                    if (!id.includes('node_modules'))
                        return undefined;
                    if (id.includes('@mui'))
                        return 'vendor-mui';
                    if (id.includes('@emotion'))
                        return 'vendor-emotion';
                    if (id.includes('@tanstack'))
                        return 'vendor-tanstack';
                    if (id.includes('react-router'))
                        return 'vendor-react-router';
                    if (id.includes('react'))
                        return 'vendor-react';
                    if (id.includes('zod'))
                        return 'vendor-zod';
                    return 'vendor';
                },
            },
        },
    },
    server: {
        host: host,
        port: port,
        https: https,
        // Der optionale Playwright-Container erreicht Vite ueber den Compose-
        // Servicenamen. Andere Hostnamen bleiben weiterhin gesperrt.
        allowedHosts: ['frontend'],
        watch: {
            usePolling: usePolling,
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
                rewrite: function (path) { return path.replace(/^\/archiv/, ''); },
            },
            '/api': {
                target: proxyTarget,
                changeOrigin: true,
                secure: false,
            },
        },
    },
    preview: {
        host: host,
        port: previewPort,
        https: https,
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
                rewrite: function (path) { return path.replace(/^\/archiv/, ''); },
            },
            '/api': {
                target: proxyTarget,
                changeOrigin: true,
                secure: false,
            },
        },
    },
});
